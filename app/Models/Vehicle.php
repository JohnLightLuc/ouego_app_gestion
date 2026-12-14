<?php

namespace App\Models;

use App\Models\Concerns\Archivable;
use Carbon\CarbonInterface;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;

class Vehicle extends Model
{
    use Archivable;

    public const MODES = ['recette' => 'Recette', 'appro' => 'Approvisionnement'];

    public const STATUSES = ['available' => 'Disponible', 'broken' => 'En panne', 'out_of_service' => 'Hors service'];

    protected $casts = [
        'inspection_due_on' => 'immutable_date',
        'insurance_due_on' => 'immutable_date',
        'archived_at' => 'datetime',
        'weekly_target' => 'integer',
    ];

    public function driver(): BelongsTo
    {
        return $this->belongsTo(Driver::class);
    }

    public function breakdowns(): HasMany
    {
        return $this->hasMany(Breakdown::class);
    }

    public function loan(): HasOne
    {
        return $this->hasOne(Loan::class)->latestOfMany();
    }

    /** Un véhicule en panne immobilisante ce jour-là ne peut recevoir aucune course (RG-04). */
    public function isAvailableOn(CarbonInterface $date): bool
    {
        if ($this->status === 'out_of_service' || $this->archived_at) {
            return false;
        }

        return ! $this->breakdowns
            ->where('severity', 'blocking')
            ->contains(fn (Breakdown $b) => $b->covers($date));
    }

    public function auditLabel(): string
    {
        return 'Véhicule '.$this->plate;
    }
}
