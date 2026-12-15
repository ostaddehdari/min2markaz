<?php

namespace App\Support;

use App\Models\AuditLog;
use App\Models\User;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Http\Request;

final class Audit
{
    public static function record(
        string $event,
        ?Request $request = null,
        string $level = 'info',
        array $context = [],
        ?Model $subject = null,
        ?string $action = null,
        ?User $actor = null,
    ): void {
        try {
            AuditLog::create([
                'actor_id' => $actor?->id ?? optional($request?->user())->id,
                'subject_type' => $subject?->getMorphClass(),
                'subject_id' => $subject?->getKey(),
                'event' => mb_substr($event,0,150),
                'action' => $action,
                'level' => $level,
                'route' => $request ? mb_substr($request->path(),0,255) : null,
                'ip_address' => $request?->ip(),
                'user_agent' => $request ? mb_substr($request->userAgent() ?? '',0,200) : null,
                'context' => $context,
            ]);
        } catch (\Throwable $e) {
            \Illuminate\Support\Facades\Log::warning('Audit write failed', ['type'=>class_basename($e)]);
        }
    }
}
