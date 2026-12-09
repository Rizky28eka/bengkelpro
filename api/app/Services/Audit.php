<?php

namespace App\Services;

use App\Models\AuditLog;
use App\Models\User;
use Illuminate\Database\Eloquent\Model;

/** Titik tunggal pencatatan aksi sensitif (siapa, kapan, apa, sebelum, sesudah). Hanya menambah. */
class Audit
{
    /**
     * @param  array<string, mixed>|null  $before
     * @param  array<string, mixed>|null  $after
     */
    public static function record(string $action, ?Model $subject = null, ?array $before = null, ?array $after = null): AuditLog
    {
        $user = auth()->check() ? auth()->user() : null;
        $orgId = $subject?->getAttribute('organization_id') ?? ($user instanceof User ? $user->organization_id : null);
        if ($user instanceof User && $user->organization_id !== $orgId) {
            $user = null;
        }

        return AuditLog::create([
            'organization_id' => $orgId,
            'user_id' => $user instanceof User ? $user->id : null,
            'action' => $action,
            'subject_type' => $subject ? class_basename($subject) : null,
            'subject_id' => $subject?->getKey(),
            'before' => $before,
            'after' => $after,
            'ip' => request()->ip(),
        ]);
    }
}
