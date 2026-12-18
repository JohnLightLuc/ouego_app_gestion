<?php

namespace App\Models;

use App\Domain\RevenueMath;
use App\Models\Concerns\Archivable;
use App\Services\Settings;
use Carbon\CarbonInterface;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;

class Vehicle extends Model
{
    use Archivable;

    public const MODES = ['recette' => 'Recette', 'appro' => 'Approvisionnement', 'location' => 'Location'];

    /** Modes suivis dans la grille des recettes. */
    public const REVENUE_MODES = ['recette', 'location'];

    public const STATUSES = ['available' => 'Disponible', 'broken' => 'En panne', 'out_of_service' => 'Hors service'];

    protected $casts = [
        'inspection_due_on' => 'immutable_date',
        'insurance_due_on' => 'immutable_date',
        'archived_at' => 'datetime',
        'weekly_target' => 'integer',
        'rental_daily_rate' => 'integer',
    ];

    public function driver(): BelongsTo
    {
        return $this->belongsTo(Driver::class);
    }

    /** Client du contrat de location en cours. */
    public function rentalClient(): BelongsTo
    {
        return $this->belongsTo(Client::class, 'rental_client_id');
    }

    public function isRental(): bool
    {
        return $this->mode === 'location';
    }

    /** Recette attendue sur une semaine : tarif journalier du contrat × 6 jours en location, objectif hebdomadaire sinon. */
    public function weeklyExpected(CarbonInterface $date): int
    {
        if ($this->isRental()) {
            return (int) $this->rental_daily_rate * RevenueMath::WORKING_DAYS;
        }

        return (int) ($this->weekly_target ?? Settings::get('default_weekly_target', $date));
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
