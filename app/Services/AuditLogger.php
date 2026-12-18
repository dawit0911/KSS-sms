<?php

namespace App\Services;

use App\Models\AuditLog;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Str;

class AuditLogger
{
    public function log(
        string $action,
        ?Model $subject = null,
        ?array $old = null,
        ?array $new = null,
        string $source = 'web',
    ): AuditLog {
        $user = Auth::user();
        $request = request();

        if (! $request->attributes->has('request_id')) {
            $request->attributes->set('request_id', (string) Str::uuid());
        }

        return AuditLog::create([
            'actor_user_id' => $user?->id,
            'actor_role' => $user
                ? ($user->roles->where('is_active', true)->pluck('slug')->implode(',') ?: null)
                : null,
            'action' => $action,
            'auditable_type' => $subject ? $subject::class : null,
            'auditable_id' => $subject?->getKey(),
            'old_values' => $old,
            'new_values' => $new,
            'source' => $source,
            'ip_address' => $request->ip(),
            'user_agent' => Str::limit((string) $request->userAgent(), 480, ''),
            'request_id' => $request->attributes->get('request_id'),
        ]);
    }
}