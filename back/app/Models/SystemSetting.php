<?php

namespace App\Models;

use Illuminate\Contracts\Encryption\DecryptException;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Crypt;

class SystemSetting extends Model
{
    public const SENSITIVE_KEYS = [
        'groq_api_key',
        'meta_app_secret',
        'tiktok_client_secret',
        'google_client_secret',
        'fawry_security_key',
        'firebase_service_account_json',
    ];

    protected $fillable = [
        'key',
        'value',
        'group',
    ];

    /**
     * Determine whether the given setting key holds a sensitive credential.
     */
    public static function isSensitiveKey(string $key): bool
    {
        return in_array($key, self::SENSITIVE_KEYS, true);
    }

    /**
     * Get a setting value by key.
     */
    public static function get(string $key, mixed $default = null): mixed
    {
        try {
            $setting = static::where('key', $key)->first();
        } catch (\Throwable) {
            return $default;
        }

        if (! $setting) {
            return $default;
        }

        $val = $setting->value;

        if (static::isSensitiveKey($key) && $val !== null && $val !== '') {
            try {
                $val = Crypt::decryptString($val);
            } catch (DecryptException) {
                // Fall back to legacy plaintext value when row is not encrypted yet.
            }
        }

        // Try decoding JSON if possible
        $decoded = json_decode($val, true);
        if (json_last_error() === JSON_ERROR_NONE && (is_array($decoded) || is_object($decoded))) {
            return $decoded;
        }

        return $val;
    }

    /**
     * Set a setting value by key.
     */
    public static function set(string $key, mixed $value, string $group = 'general'): self
    {
        $storedValue = is_array($value) || is_object($value) ? json_encode($value) : (string) $value;

        if (static::isSensitiveKey($key) && $storedValue !== '') {
            $storedValue = Crypt::encryptString($storedValue);
        }

        return static::updateOrCreate(
            ['key' => $key],
            ['value' => $storedValue, 'group' => $group]
        );
    }
}
