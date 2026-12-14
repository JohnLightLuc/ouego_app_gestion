<?php

namespace App\Models;

use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Week extends Model
{
    public const STATUSES = [
        'brouillon' => 'Brouillon',
        'soumise' => 'Soumise',
        'rejetee' => 'Rejetée',
        'validee' => 'Validée',
        'decaissee' => 'Décaissée',
        'en_cours' => 'En cours',
        'en_cloture' => 'En clôture',
        'cloturee' => 'Clôturée',
    ];

    /** Statuts où le budget peut encore être modifié par l'Office Manager. */
    public const EDITABLE = ['brouillon', 'rejetee'];

    /** Statuts où des dépenses peuvent être imputées (budget validé). */
    public const SPENDABLE = ['validee', 'decaissee', 'en_cours'];

    protected $casts = [
        'starts_on' => 'immutable_date',
        'ends_on' => 'immutable_date',
        'submitted_at' => 'datetime',
        'decided_at' => 'datetime',
        'closing_prepared_at' => 'datetime',
        'closed_at' => 'datetime',
    ];

    public function lines(): HasMany
    {
        return $this->hasMany(BudgetLine::class)->orderBy('position');
    }

    public function disbursements(): HasMany
    {
        return $this->hasMany(Disbursement::class)->orderBy('paid_on');
    }

    public function trips(): HasMany
    {
        return $this->hasMany(Trip::class);
    }

    public function expenses(): HasMany
    {
        return $this->hasMany(Expense::class);
    }

    public function officeNeeds(): HasMany
    {
        return $this->hasMany(OfficeNeed::class);
    }

    public function allowances(): HasMany
    {
        return $this->hasMany(SupplyAllowance::class);
    }

    public function targets(): HasMany
    {
        return $this->hasMany(TruckTarget::class);
    }

    public function truckDays(): HasMany
    {
        return $this->hasMany(TruckDay::class);
    }

    public function interventions(): HasMany
    {
        return $this->hasMany(Intervention::class);
    }

    public function driverPayments(): HasMany
    {
        return $this->hasMany(DriverPayment::class);
    }

    public function submitter(): BelongsTo
    {
        return $this->belongsTo(User::class, 'submitted_by');
    }

    public function decider(): BelongsTo
    {
        return $this->belongsTo(User::class, 'decided_by');
    }

    public function closer(): BelongsTo
    {
        return $this->belongsTo(User::class, 'closed_by');
    }

    public function code(): string
    {
        return 'S'.$this->starts_on->isoWeek;
    }

    public function label(): string
    {
        return $this->code().' · '.$this->starts_on->format('d/m/Y').' – '.$this->ends_on->format('d/m/Y');
    }

    /** Les six jours ouvrables, du lundi au samedi. */
    public function days(): array
    {
        return array_map(fn ($i) => $this->starts_on->addDays($i), range(0, 5));
    }

    public function contains(CarbonImmutable|string $date): bool
    {
        $d = is_string($date) ? CarbonImmutable::parse($date) : $date;

        return $d->betweenIncluded($this->starts_on, $this->ends_on);
    }

    public function isEditable(): bool
    {
        return in_array($this->status, self::EDITABLE, true);
    }

    public function isSpendable(): bool
    {
        return in_array($this->status, self::SPENDABLE, true);
    }

    public function isClosed(): bool
    {
        return $this->status === 'cloturee';
    }

    public function previous(): ?Week
    {
        return static::where('starts_on', '<', $this->starts_on)->orderByDesc('starts_on')->first();
    }

    public function next(): ?Week
    {
        return static::where('starts_on', '>', $this->starts_on)->orderBy('starts_on')->first();
    }

    public function auditLabel(): string
    {
        return 'Semaine '.$this->code();
    }

    public function toOption(): array
    {
        return [
            'id' => $this->id,
            'code' => $this->code(),
            'label' => $this->label(),
            'status' => $this->status,
            'status_label' => self::STATUSES[$this->status] ?? $this->status,
        ];
    }
}
