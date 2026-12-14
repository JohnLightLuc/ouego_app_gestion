<?php

namespace App\Models\Concerns;

use Illuminate\Database\Eloquent\Builder;

/**
 * Un élément de référentiel déjà utilisé n'est jamais supprimé : il est archivé et disparaît des listes de sélection.
 */
trait Archivable
{
    public function scopeActive(Builder $query): Builder
    {
        return $query->whereNull($this->getTable().'.archived_at');
    }
}
