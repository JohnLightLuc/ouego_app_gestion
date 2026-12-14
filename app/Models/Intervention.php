<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Relations\BelongsTo;

class Intervention extends Model
{
    public const TYPES = ['repair' => 'Réparation', 'service' => 'Entretien'];

    protected $casts = ['date' => 'immutable_date', 'parts_amount' => 'integer', 'labor_amount' => 'integer'];

    public function vehicle(): BelongsTo
    {
        return $this->belongsTo(Vehicle::class);
    }

    public function week(): BelongsTo
    {
        return $this->belongsTo(Week::class);
    }

    public function breakdown(): BelongsTo
    {
        return $this->belongsTo(Breakdown::class);
    }

    public function total(): int
    {
        return $this->parts_amount + $this->labor_amount;
    }

    public function auditLabel(): string
    {
        return 'Intervention '.($this->vehicle?->plate ?? '').' · '.$this->parts_label;
    }
}
