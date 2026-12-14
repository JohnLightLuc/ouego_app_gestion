<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class BudgetLine extends Model
{
    public const CATEGORIES = [
        'appro' => 'Approvisionnements',
        'maintenance' => 'Maintenance des camions',
        'bureau' => 'Bureau',
        'ouedam' => 'Chantier OUEDAM 4',
        'autre' => 'Autre budget',
        'custom' => 'Rubrique ajoutée',
    ];

    public const DECISIONS = [
        'pending' => 'En attente',
        'validated' => 'Validée',
        'adjusted' => 'Validée · ajustée',
        'rejected' => 'Rejetée',
    ];

    protected $casts = [
        'requires_detail' => 'boolean',
        'planned_amount' => 'integer',
        'carryover_amount' => 'integer',
        'validated_amount' => 'integer',
    ];

    public function week(): BelongsTo
    {
        return $this->belongsTo(Week::class);
    }

    public function expenses(): HasMany
    {
        return $this->hasMany(Expense::class);
    }

    public function isValidated(): bool
    {
        return in_array($this->decision, ['validated', 'adjusted'], true);
    }

    /** Montant retenu dans le budget global : seul un montant validé compte (RG-08). */
    public function validatedOrZero(): int
    {
        return $this->isValidated() ? (int) $this->validated_amount : 0;
    }

    /** Les montants des rubriques Approvisionnements et Bureau viennent de leur annexe. */
    public function isComputed(): bool
    {
        return in_array($this->category, ['appro', 'bureau'], true);
    }

    public function auditLabel(): string
    {
        return 'Rubrique '.$this->label.' · '.($this->week?->code() ?? '');
    }
}
