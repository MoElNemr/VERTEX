<?php

namespace App\Console\Commands;

use App\Models\MessageAttachment;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Storage;

class PruneExpiredMediaCommand extends Command
{
    /**
     * The name and signature of the console command.
     */
    protected $signature = 'media:prune';

    /**
     * The console command description.
     */
    protected $description = 'Delete expired chat media attachments older than 3 days';

    /**
     * Execute the console command.
     */
    public function handle(): int
    {
        $prunedCount = 0;

        MessageAttachment::query()
            ->where('is_expired', false)
            ->whereNotNull('expires_at')
            ->where('expires_at', '<=', now())
            ->chunkById(100, function ($attachments) use (&$prunedCount): void {
                foreach ($attachments as $attachment) {
                    $disk = $attachment->disk ?: 'local';

                    if (! empty($attachment->file_path) && ! str_starts_with($attachment->file_path, 'http')) {
                        Storage::disk($disk)->delete($attachment->file_path);
                    }

                    $attachment->update([
                        'is_expired' => true,
                        'file_path' => null,
                    ]);

                    $prunedCount++;
                }
            });

        $this->info("Pruned {$prunedCount} expired media attachment(s).");

        return self::SUCCESS;
    }
}
