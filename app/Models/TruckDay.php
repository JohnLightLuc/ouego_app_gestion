<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Relations\BelongsTo;

class TruckDay extends Model
{
    public const STATUSES = [
        'T' => 'Journée',
        'D' => 'Demi-journée',
        'P' => 'Panne',
        'A' => 'Affecté',
        'F' => 'Férié',
    ];

    public const PAYMENT_MODES = ['Espèces', 'Mobile money'];

    protected $casts = ['date' => 'immutable_date', 'amount' => 'integer'];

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

    public function client(): BelongsTo
    {
        return $this->belongsTo(Client::class);
    }

    public function auditLabel(): string
    {
        return 'Statut '.($this->vehicle?->plate ?? '').' · '.$this->date?->format('d/m');
    }
}
