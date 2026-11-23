<?php

namespace App\Services;

use App\Models\AuditLog;
use Illuminate\Http\Request;

class AuditLogService
{
    /**
     * Daftar field sensitif yang tidak boleh pernah dicatat ke dalam audit_logs.
     */
    private const SENSITIVE_KEYS = [
        'password',
        'password_confirmation',
        'token',
        'remember_token',
        'kk_number_encrypted',
        'nik_head_encrypted',
        'kk_number',
        'nik_head',
    ];

    /**
     * Mencatat jejak audit aktivitas penting secara aman.
     */
    public static function record(
        string $action,
        string $auditableType,
        int $auditableId,
        string $description,
        ?array $oldValues = null,
        ?array $newValues = null,
        ?int $actorUserId = null,
        ?Request $request = null
    ): AuditLog {
        $req = $request ?? request();
        $actorId = $actorUserId ?? ($req?->user()?->id);

        return AuditLog::create([
            'actor_user_id' => $actorId,
            'action' => $action,
            'auditable_type' => $auditableType,
            'auditable_id' => $auditableId,
            'description' => $description,
            'old_values' => $oldValues ? self::sanitize($oldValues) : null,
            'new_values' => $newValues ? self::sanitize($newValues) : null,
            'ip_address' => $req?->ip(),
            'user_agent' => $req ? substr((string) $req->userAgent(), 0, 500) : null,
            'created_at' => now(),
        ]);
    }

    private static function sanitize(array $data): array
    {
        foreach (self::SENSITIVE_KEYS as $key) {
            if (array_key_exists($key, $data)) {
                $data[$key] = '[REDACTED]';
            }
        }
        return $data;
    }
}
