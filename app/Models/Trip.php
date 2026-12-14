<?php

namespace App\Models;

use App\Domain\TripCost;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class Trip extends Model
{
    public const STATUSES = [
        'planned' => 'Planifiée',
        'done' => 'Réalisée',
        'postponed' => 'Reportée',
        'cancelled' => 'Annulée',
    ];

    protected $casts = [
        'date' => 'immutable_date',
        'planned' => 'boolean',
        'fees' => 'array',
        'est_fees' => 'integer',
        'est_fuel' => 'integer',
        'fuel' => 'integer',
        'quantity' => 'float',
        'quantity_delivered' => 'float',
        'done_at' => 'datetime',
    ];

    public function week(): BelongsTo
    {
        return $this->belongsTo(Week::class);
    }

    public function vehicle(): BelongsTo
    {
        return $this->belongsTo(Vehicle::class);
    }

    public function driver(): BelongsTo
    {
        return $this->belongsTo(Driver::class);
    }

    public function quarry(): BelongsTo
    {
        return $this->belongsTo(Quarry::class);
    }

    public function goods(): BelongsTo
    {
        return $this->belongsTo(Goods::class);
    }

    public function site(): BelongsTo
    {
        return $this->belongsTo(Site::class);
    }

    public function estimatedCost(): int
    {
        return TripCost::estimated($this->est_fees, $this->est_fuel);
    }

    public function actualCost(): int
    {
        return $this->status === 'done' ? TripCost::actual($this->fees ?? [], (int) $this->fuel) : 0;
    }

    public function auditLabel(): string
    {
        return 'Course '.$this->date?->format('d/m').($this->time ? ' '.$this->time : '').' · '.($this->vehicle?->plate ?? '');
    }
}
