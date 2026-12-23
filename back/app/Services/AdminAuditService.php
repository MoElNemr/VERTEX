<?php

namespace App\Services;

use App\Models\Admin;
use App\Models\AdminAuditLog;
use Illuminate\Database\Eloquent\Model;

/**
 * تسجيل سجل التدقيق الإداري غير القابل للتعديل لكافة عمليات السوبر أدمن الحساسة.
 */
class AdminAuditService
{
    /**
     * Record an immutable admin audit log entry.
     *
     * @param  array<string, mixed>  $metadata
     */
    public function record(
        Admin $admin,
        string $action,
        string $summary,
        ?Model $target = null,
        array $metadata = [],
        ?string $ipAddress = null
    ): AdminAuditLog {
        return AdminAuditLog::create([
            'admin_id' => $admin->id,
            'action' => $action,
            'target_type' => $target?->getMorphClass(),
            'target_id' => $target?->getKey(),
            'summary' => mb_substr($summary, 0, 255),
            'metadata' => $metadata !== [] ? $metadata : null,
            'ip_address' => $ipAddress ?? request()?->ip(),
            'created_at' => now(),
        ]);
    }
}
