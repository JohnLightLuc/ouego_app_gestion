<?php

namespace App\Models\Concerns;

use App\Support\Audit;
use Illuminate\Support\Arr;

/**
 * Trace automatiquement chaque création, modification et suppression dans le journal d'audit (GC-F14).
 */
trait Auditable
{
    protected static array $auditHidden = ['created_at', 'updated_at', 'password', 'remember_token'];

    public static function bootAuditable(): void
    {
        static::created(function ($model) {
            Audit::record('created', $model, null, $model->auditAttributes());
        });

        static::updated(function ($model) {
            $changes = Arr::except($model->getChanges(), static::$auditHidden);
            if ($changes === []) {
                return;
            }
            $before = Arr::only($model->getOriginal(), array_keys($changes));
            Audit::record('updated', $model, $before, $changes);
        });

        static::deleted(function ($model) {
            Audit::record('deleted', $model, $model->auditAttributes(), null);
        });
    }

    public function auditAttributes(): array
    {
        return Arr::except($this->getAttributes(), static::$auditHidden);
    }

    /** Libellé lisible de l'objet dans le journal d'audit. */
    public function auditLabel(): string
    {
        return class_basename($this).' #'.$this->getKey();
    }
}
