<?php

namespace App\Models;

use App\Domain\TripCost;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class RouteTemplate extends Model
{
    protected $casts = ['fees' => 'array'];

    public function quarry(): BelongsTo
    {
        return $this->belongsTo(Quarry::class);
    }

    public function site(): BelongsTo
    {
        return $this->belongsTo(Site::class);
    }

    public function feesTotal(): int
    {
        return TripCost::fees($this->fees ?? []);
    }

    public function auditLabel(): string
    {
        return 'Modèle de trajet '.($this->quarry?->name ?? '').' → '.($this->site?->name ?? '');
    }
}
