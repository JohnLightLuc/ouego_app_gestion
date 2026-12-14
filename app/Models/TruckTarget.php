<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Relations\BelongsTo;

class TruckTarget extends Model
{
    protected $casts = ['expected_amount' => 'integer'];

    public function week(): BelongsTo
    {
        return $this->belongsTo(Week::class);
    }

    public function vehicle(): BelongsTo
    {
        return $this->belongsTo(Vehicle::class);
    }

    public function auditLabel(): string
    {
        return 'Objectif '.($this->vehicle?->plate ?? '').' · '.($this->week?->code() ?? '');
    }
}
