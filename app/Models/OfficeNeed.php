<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class OfficeNeed extends Model
{
    public const CATEGORIES = ['Fournitures', 'Communication', 'Entretien', 'Transport', 'Divers'];

    public const PRIORITIES = ['haute' => 'Haute', 'normale' => 'Normale', 'basse' => 'Basse'];

    protected $casts = ['quantity' => 'integer', 'unit_price' => 'integer'];

    public function week(): BelongsTo
    {
        return $this->belongsTo(Week::class);
    }

    public function expenses(): HasMany
    {
        return $this->hasMany(Expense::class);
    }

    public function amount(): int
    {
        return $this->quantity * $this->unit_price;
    }

    public function auditLabel(): string
    {
        return 'Besoin du bureau « '.$this->label.' »';
    }
}
