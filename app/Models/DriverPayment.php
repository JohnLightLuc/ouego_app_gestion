<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Relations\BelongsTo;

class DriverPayment extends Model
{
    protected $casts = ['date' => 'immutable_date', 'amount' => 'integer'];

    public function driver(): BelongsTo
    {
        return $this->belongsTo(Driver::class);
    }

    public function week(): BelongsTo
    {
        return $this->belongsTo(Week::class);
    }

    public function auditLabel(): string
    {
        return 'Versement '.($this->driver?->name ?? '');
    }
}
