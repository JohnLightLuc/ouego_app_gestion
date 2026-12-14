<?php

namespace App\Models;

use App\Models\Concerns\Archivable;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class Site extends Model
{
    use Archivable;

    public const STATUSES = ['open' => 'Ouvert', 'done' => 'Terminé'];

    protected $casts = ['archived_at' => 'datetime'];

    public function client(): BelongsTo
    {
        return $this->belongsTo(Client::class);
    }

    public function auditLabel(): string
    {
        return 'Chantier '.$this->name;
    }
}
