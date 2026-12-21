<?php

namespace App\Services;

use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use InvalidArgumentException;

class MediaStorageService
{
    public const MAX_BYTES = 15728640; // 15 MB

    public const RETENTION_DAYS = 3;

    protected const MIME_EXTENSION_MAP = [
        'image/jpeg' => 'jpg',
        'image/jpg' => 'jpg',
        'image/png' => 'png',
        'image/gif' => 'gif',
        'image/webp' => 'webp',
        'image/bmp' => 'bmp',
        'image/heic' => 'heic',
        'image/heif' => 'heif',
        'audio/ogg' => 'ogg',
        'audio/opus' => 'opus',
        'audio/mpeg' => 'mp3',
        'audio/mp3' => 'mp3',
        'audio/mp4' => 'm4a',
        'audio/m4a' => 'm4a',
        'audio/x-m4a' => 'm4a',
        'audio/wav' => 'wav',
        'audio/x-wav' => 'wav',
        'audio/webm' => 'webm',
        'audio/aac' => 'aac',
        'audio/amr' => 'amr',
        'video/mp4' => 'mp4',
        'application/pdf' => 'pdf',
    ];

    protected const EXTENSION_MIME_MAP = [
        'jpg' => 'image/jpeg',
        'jpeg' => 'image/jpeg',
        'png' => 'image/png',
        'gif' => 'image/gif',
        'webp' => 'image/webp',
        'ogg' => 'audio/ogg',
        'oga' => 'audio/ogg',
        'opus' => 'audio/opus',
        'mp3' => 'audio/mpeg',
        'm4a' => 'audio/mp4',
        'wav' => 'audio/wav',
        'webm' => 'audio/webm',
        'aac' => 'audio/aac',
        'amr' => 'audio/amr',
        'mp4' => 'video/mp4',
        'pdf' => 'application/pdf',
    ];

    /**
     * Store an uploaded file from an agent onto the private local disk with a 3-day TTL.
     *
     * @return array<string, mixed>
     */
    public function storeFromUpload(UploadedFile $file, int $businessId): array
    {
        $size = (int) $file->getSize();
        if ($size <= 0 || $size > self::MAX_BYTES) {
            throw new InvalidArgumentException('حجم الملف يتجاوز الحد الأقصى المسموح به (15 ميجابايت).');
        }

        $mime = $this->normalizeMime((string) ($file->getMimeType() ?: $file->getClientMimeType()));
        if ($mime === 'application/octet-stream' || $mime === '') {
            $extGuess = strtolower((string) $file->getClientOriginalExtension());
            $mime = self::EXTENSION_MIME_MAP[$extGuess] ?? $mime;
        }

        if (! $this->isAllowedMime($mime)) {
            throw new InvalidArgumentException('نوع الملف غير مدعوم. الأنواع المسموحة: الصور، الصوتيات، فيديو MP4، وملفات PDF.');
        }

        $originalName = $file->getClientOriginalName() ?: 'attachment';
        $ext = $this->resolveExtension($mime, $originalName);
        $path = $this->buildStoragePath($businessId, $ext);

        Storage::disk('local')->putFileAs(dirname($path), $file, basename($path));

        return [
            'disk' => 'local',
            'file_path' => $path,
            'file_type' => $this->resolveFileType($mime),
            'mime_type' => $mime,
            'file_size' => $size,
            'file_name' => $this->sanitizeFilename($originalName, $ext),
            'expires_at' => now()->addDays(self::RETENTION_DAYS),
        ];
    }

    /**
     * Download remote channel media safely onto private local disk without persisting secrets or expiring CDN URLs.
     *
     * @param  array<string, string>  $headers
     * @return array<string, mixed>|null
     */
    public function storeFromUrl(string $url, int $businessId, array $headers = [], ?string $fallbackExt = null): ?array
    {
        if (! $this->isSafeRemoteUrl($url)) {
            Log::warning('Rejected unsafe remote media URL.', ['business_id' => $businessId]);

            return null;
        }

        try {
            $request = Http::timeout(15);
            if ($headers !== []) {
                $request = $request->withHeaders($headers);
            }

            $response = $request->get($url);
            if (! $response->successful()) {
                Log::warning('Remote media download returned non-success status.', [
                    'business_id' => $businessId,
                    'status' => $response->status(),
                ]);

                return null;
            }

            $contentLength = (int) $response->header('Content-Length', 0);
            if ($contentLength > self::MAX_BYTES) {
                Log::warning('Remote media exceeds 15MB Content-Length limit.', ['business_id' => $businessId]);

                return null;
            }

            $content = $response->body();
            $size = strlen($content);
            if ($size === 0 || $size > self::MAX_BYTES) {
                Log::warning('Remote media body empty or exceeds 15MB limit.', [
                    'business_id' => $businessId,
                    'size' => $size,
                ]);

                return null;
            }

            $mime = $this->normalizeMime((string) $response->header('Content-Type', ''));
            if ($mime === '' || $mime === 'application/octet-stream') {
                $detected = $this->detectMimeFromBuffer($content);
                if ($detected !== '' && $detected !== 'application/octet-stream') {
                    $mime = $detected;
                } elseif ($fallbackExt !== null) {
                    $mime = self::EXTENSION_MIME_MAP[strtolower(ltrim($fallbackExt, '.'))] ?? $mime;
                }
            }

            if (! $this->isAllowedMime($mime)) {
                Log::warning('Remote media rejected due to unsupported MIME type.', [
                    'business_id' => $businessId,
                    'mime' => $mime,
                ]);

                return null;
            }

            $urlPath = (string) parse_url($url, PHP_URL_PATH);
            $urlBase = $urlPath !== '' ? basename($urlPath) : '';
            $ext = $this->resolveExtension($mime, $urlBase, $fallbackExt);
            $path = $this->buildStoragePath($businessId, $ext);

            Storage::disk('local')->put($path, $content);

            return [
                'disk' => 'local',
                'file_path' => $path,
                'file_type' => $this->resolveFileType($mime),
                'mime_type' => $mime,
                'file_size' => $size,
                'file_name' => $this->sanitizeFilename($urlBase !== '' ? $urlBase : "media.{$ext}", $ext),
                'expires_at' => now()->addDays(self::RETENTION_DAYS),
            ];
        } catch (\Throwable $e) {
            Log::warning('Remote media download failed.', [
                'business_id' => $businessId,
                'error' => $e->getMessage(),
            ]);

            return null;
        }
    }

    /**
     * Store base64-encoded media (e.g., decrypted WhatsApp media from wa-server) on local disk.
     *
     * @return array<string, mixed>|null
     */
    public function storeFromBase64(string $base64, string $mime, int $businessId, ?string $filename = null): ?array
    {
        $cleaned = preg_replace('/^data:[^;]+;base64,/i', '', trim($base64)) ?? '';
        if ($cleaned === '') {
            return null;
        }

        $binary = base64_decode($cleaned, true);
        if ($binary === false || $binary === '') {
            return null;
        }

        return $this->storeFromBinary($binary, $mime, $businessId, $filename);
    }

    /**
     * Store raw binary media on the private local disk with a 3-day TTL.
     *
     * @return array<string, mixed>|null
     */
    public function storeFromBinary(string $binary, string $mime, int $businessId, ?string $filename = null): ?array
    {
        if ($binary === '') {
            return null;
        }

        $size = strlen($binary);
        if ($size > self::MAX_BYTES) {
            Log::warning('Binary media exceeds 15MB limit.', ['business_id' => $businessId, 'size' => $size]);

            return null;
        }

        $normalizedMime = $this->normalizeMime($mime);
        if ($normalizedMime === '' || $normalizedMime === 'application/octet-stream') {
            $detected = $this->detectMimeFromBuffer($binary);
            if ($detected !== '' && $detected !== 'application/octet-stream') {
                $normalizedMime = $detected;
            } elseif ($filename !== null && str_contains($filename, '.')) {
                $extGuess = strtolower((string) pathinfo($filename, PATHINFO_EXTENSION));
                $normalizedMime = self::EXTENSION_MIME_MAP[$extGuess] ?? $normalizedMime;
            }
        }

        if (! $this->isAllowedMime($normalizedMime)) {
            Log::warning('Binary media rejected due to unsupported MIME type.', [
                'business_id' => $businessId,
                'mime' => $normalizedMime,
            ]);

            return null;
        }

        $ext = $this->resolveExtension($normalizedMime, $filename);
        $path = $this->buildStoragePath($businessId, $ext);

        Storage::disk('local')->put($path, $binary);

        return [
            'disk' => 'local',
            'file_path' => $path,
            'file_type' => $this->resolveFileType($normalizedMime),
            'mime_type' => $normalizedMime,
            'file_size' => $size,
            'file_name' => $this->sanitizeFilename($filename ?: "media.{$ext}", $ext),
            'expires_at' => now()->addDays(self::RETENTION_DAYS),
        ];
    }

    /**
     * Stage inbound media metadata in cache so webhook queues avoid large base64 payloads.
     *
     * @param  array<string, mixed>  $storedMedia
     */
    public function stageInboundMedia(array $storedMedia, int $businessId): string
    {
        $mediaRef = Str::uuid()->toString();
        Cache::put("wa_staged_media:{$businessId}:{$mediaRef}", $storedMedia, now()->addHour());

        return $mediaRef;
    }

    /**
     * Resolve staged inbound media by reference without deleting it (safe for retries and multi-store sync).
     *
     * @return array<string, mixed>|null
     */
    public function resolveStagedMedia(string $mediaRef, int $targetBusinessId, ?int $sourceBusinessId = null): ?array
    {
        $lookupBusinessId = $sourceBusinessId ?? $targetBusinessId;
        $stored = Cache::get("wa_staged_media:{$lookupBusinessId}:{$mediaRef}");

        if (! is_array($stored) || empty($stored['file_path'])) {
            return null;
        }

        $disk = (string) ($stored['disk'] ?? 'local');
        $filePath = (string) $stored['file_path'];

        if (! Storage::disk($disk)->exists($filePath)) {
            return null;
        }

        if ($targetBusinessId !== $lookupBusinessId) {
            $ext = $this->resolveExtension(
                (string) ($stored['mime_type'] ?? ''),
                (string) ($stored['file_name'] ?? $filePath)
            );
            $targetPath = $this->buildStoragePath($targetBusinessId, $ext);

            if (! Storage::disk($disk)->copy($filePath, $targetPath)) {
                return null;
            }

            $stored['file_path'] = $targetPath;
        }

        return $stored;
    }

    /**
     * Check whether a MIME type is permitted for chat attachments.
     */
    public function isAllowedMime(string $mime): bool
    {
        $normalized = $this->normalizeMime($mime);
        if ($normalized === '' || $normalized === 'image/svg+xml') {
            return false;
        }

        return str_starts_with($normalized, 'image/')
            || str_starts_with($normalized, 'audio/')
            || in_array($normalized, ['video/mp4', 'application/pdf'], true);
    }

    /**
     * Map a MIME type to the logical message attachment category.
     */
    public function resolveFileType(string $mime): string
    {
        $normalized = $this->normalizeMime($mime);

        if (str_starts_with($normalized, 'image/')) {
            return 'image';
        }

        if (str_starts_with($normalized, 'audio/')) {
            return 'audio';
        }

        if (str_starts_with($normalized, 'video/')) {
            return 'video';
        }

        return 'document';
    }

    protected function buildStoragePath(int $businessId, string $ext): string
    {
        return sprintf(
            'chat-media/%d/%s/%s.%s',
            $businessId,
            now()->format('Y-m-d'),
            Str::uuid()->toString(),
            $ext
        );
    }

    protected function normalizeMime(string $mime): string
    {
        $parts = explode(';', strtolower(trim($mime)));

        return trim($parts[0]);
    }

    protected function detectMimeFromBuffer(string $binary): string
    {
        if (! class_exists(\finfo::class)) {
            return '';
        }

        $finfo = new \finfo(FILEINFO_MIME_TYPE);

        return $this->normalizeMime((string) $finfo->buffer($binary));
    }

    protected function resolveExtension(string $mime, ?string $originalName = null, ?string $fallbackExt = null): string
    {
        $normalized = $this->normalizeMime($mime);
        if (isset(self::MIME_EXTENSION_MAP[$normalized])) {
            return self::MIME_EXTENSION_MAP[$normalized];
        }

        if ($originalName !== null && str_contains($originalName, '.')) {
            $ext = strtolower(pathinfo($originalName, PATHINFO_EXTENSION));
            if ($ext !== '' && preg_match('/^[a-z0-9]{1,8}$/', $ext)) {
                return $ext;
            }
        }

        if ($fallbackExt !== null) {
            $cleanFallback = strtolower(ltrim($fallbackExt, '.'));
            if ($cleanFallback !== '' && preg_match('/^[a-z0-9]{1,8}$/', $cleanFallback)) {
                return $cleanFallback;
            }
        }

        return 'bin';
    }

    protected function sanitizeFilename(string $filename, string $ext): string
    {
        $base = basename($filename);
        $clean = preg_replace('/[^\p{L}\p{N}._-]+/u', '_', $base) ?? '';
        if ($clean === '' || $clean === '.' || $clean === '..') {
            return 'attachment.'.$ext;
        }

        return mb_substr($clean, 0, 180);
    }

    protected function isSafeRemoteUrl(string $url): bool
    {
        $parsed = parse_url($url);
        if (! is_array($parsed)) {
            return false;
        }

        $scheme = strtolower((string) ($parsed['scheme'] ?? ''));
        $host = strtolower((string) ($parsed['host'] ?? ''));

        if (! in_array($scheme, ['http', 'https'], true) || $host === '') {
            return false;
        }

        if (in_array($host, ['localhost', '127.0.0.1', '::1', '0.0.0.0', '169.254.169.254'], true)) {
            return app()->environment('testing');
        }

        return true;
    }
}
