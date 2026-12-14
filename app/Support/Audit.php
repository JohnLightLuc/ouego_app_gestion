<?php

namespace App\Support;

use App\Models\AuditLog;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Auth;

class Audit
{
    /** Permet de couper la journalisation (seeders, tests). */
    public static bool $enabled = true;

    public static function record(string $action, ?Model $subject, ?array $before = null, ?array $after = null, ?string $label = null): void
    {
        if (! static::$enabled) {
            return;
        }

        AuditLog::create([
            'user_id' => Auth::id(),
            'action' => $action,
            'subject_type' => $subject ? class_basename($subject) : null,
            'subject_id' => $subject?->getKey(),
            'label' => $label ?? ($subject && method_exists($subject, 'auditLabel') ? $subject->auditLabel() : '—'),
            'before' => $before,
            'after' => $after,
        ]);
    }

    /** Action métier (validation, décaissement, clôture…) avec un libellé explicite. */
    public static function action(string $action, ?Model $subject, string $label, ?array $before = null, ?array $after = null): void
    {
        static::record($action, $subject, $before, $after, $label);
    }

    public static function withoutAuditing(callable $callback): mixed
    {
        $previous = static::$enabled;
        static::$enabled = false;
        try {
            return $callback();
        } finally {
            static::$enabled = $previous;
        }
    }
}
