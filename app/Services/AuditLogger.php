<?php

namespace App\Services;

use App\Models\AuditLog;
use App\Models\User;
use Illuminate\Http\Request;

class AuditLogger
{
    /**
     * Record an immutable governance action in `audit_logs`.
     *
     * @param  array<string, mixed>|null  $oldValues
     * @param  array<string, mixed>|null  $newValues
     */
    public function record(
        ?User $actor,
        string $action,
        ?string $auditableType = null,
        string|int|null $auditableId = null,
        ?array $oldValues = null,
        ?array $newValues = null,
        ?Request $request = null,
    ): AuditLog {
        $req = $request ?? (app()->bound('request') ? request() : null);
        $ip = $req?->ip();

        return AuditLog::query()->create([
            'actor_id' => $actor?->id,
            'action' => $action,
            'auditable_type' => $auditableType,
            'auditable_id' => $auditableId !== null ? (string) $auditableId : null,
            'old_values' => $oldValues,
            'new_values' => $newValues,
            'ip_hash' => is_string($ip) && $ip !== ''
                ? hash_hmac('sha256', $ip, (string) config('app.key'))
                : null,
            'user_agent' => $req !== null ? substr((string) $req->userAgent(), 0, 255) : null,
        ]);
    }
}
