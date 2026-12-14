<?php

namespace App\Models;

use App\Models\Concerns\Archivable;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Client extends Model
{
    use Archivable;

    public const TYPES = ['particulier' => 'Particulier', 'entreprise' => 'Entreprise BTP', 'interne' => 'Interne'];

    protected $casts = ['archived_at' => 'datetime'];

    public function sites(): HasMany
    {
        return $this->hasMany(Site::class);
    }

    public function auditLabel(): string
    {
        return 'Client '.$this->name;
    }
}
