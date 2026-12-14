<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Relations\BelongsTo;

class Expense extends Model
{
    protected $casts = [
        'date' => 'immutable_date',
        'amount' => 'integer',
        'receipt_waived' => 'boolean',
    ];

    public function week(): BelongsTo
    {
        return $this->belongsTo(Week::class);
    }

    public function line(): BelongsTo
    {
        return $this->belongsTo(BudgetLine::class, 'budget_line_id');
    }

    public function need(): BelongsTo
    {
        return $this->belongsTo(OfficeNeed::class, 'office_need_id');
    }

    public function vehicle(): BelongsTo
    {
        return $this->belongsTo(Vehicle::class);
    }

    public function hasReceipt(): bool
    {
        return $this->receipt_path !== null || $this->receipt_waived;
    }

    public function auditLabel(): string
    {
        return 'Dépense « '.$this->label.' »';
    }
}
