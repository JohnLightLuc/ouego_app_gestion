<?php

namespace App\Models;

use Carbon\CarbonInterface;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class Breakdown extends Model
{
    public const SEVERITIES = ['blocking' => 'Immobilisant', 'minor' => 'Non immobilisant'];

    protected $casts = ['started_at' => 'datetime', 'ended_at' => 'datetime'];

    public function vehicle(): BelongsTo
    {
        return $this->belongsTo(Vehicle::class);
    }

    public function isOpen(): bool
    {
        return $this->ended_at === null;
    }

    /** La panne couvre-t-elle (au moins en partie) ce jour ? */
    public function covers(CarbonInterface $date): bool
    {
        $day = $date->toDateString();

        return $this->started_at->toDateString() <= $day
            && ($this->ended_at === null || $this->ended_at->toDateString() >= $day);
    }

    /** Nombre de jours d'immobilisation (jour de début et de fin compris). */
    public function daysDown(?CarbonInterface $until = null): int
    {
        if ($this->severity !== 'blocking') {
            return 0;
        }
        $end = $this->ended_at ?? $until ?? now();

        return (int) $this->started_at->copy()->startOfDay()->diffInDays($end->copy()->startOfDay()) + 1;
    }

    public function auditLabel(): string
    {
        return 'Panne '.($this->vehicle?->plate ?? '');
    }
}
