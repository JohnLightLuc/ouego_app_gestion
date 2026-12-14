<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Relations\BelongsTo;

class LoanPayment extends Model
{
    public const MODES = ['Virement', 'Prélèvement automatique', 'Chèque', 'Espèces au guichet'];

    protected $casts = ['paid_on' => 'immutable_date', 'amount' => 'integer'];

    public function loan(): BelongsTo
    {
        return $this->belongsTo(Loan::class);
    }

    public function auditLabel(): string
    {
        return 'Versement bancaire '.($this->loan?->vehicle?->plate ?? '').' · '.$this->period;
    }
}
