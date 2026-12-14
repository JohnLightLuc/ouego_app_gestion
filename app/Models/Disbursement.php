<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Relations\BelongsTo;

class Disbursement extends Model
{
    public const MODES = ['Espèces', 'Virement', 'Mobile money'];

    protected $casts = [
        'paid_on' => 'immutable_date',
        'confirmed_at' => 'datetime',
        'amount' => 'integer',
    ];

    public function week(): BelongsTo
    {
        return $this->belongsTo(Week::class);
    }

    public function creator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }

    public function confirmer(): BelongsTo
    {
        return $this->belongsTo(User::class, 'confirmed_by');
    }

    public function auditLabel(): string
    {
        return 'Décaissement '.number_format($this->amount, 0, ',', ' ').' F · '.($this->week?->code() ?? '');
    }
}
