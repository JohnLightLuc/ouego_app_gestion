<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Relations\BelongsTo;

class SupplyAllowance extends Model
{
    protected $casts = ['date' => 'immutable_date', 'amount' => 'integer', 'trips_count' => 'integer'];

    public function week(): BelongsTo
    {
        return $this->belongsTo(Week::class);
    }

    public function driver(): BelongsTo
    {
        return $this->belongsTo(Driver::class);
    }

    public function vehicle(): BelongsTo
    {
        return $this->belongsTo(Vehicle::class);
    }

    public function auditLabel(): string
    {
        return 'Forfait approvisionnement '.($this->driver?->name ?? '').' · '.$this->date?->format('d/m');
    }
}
