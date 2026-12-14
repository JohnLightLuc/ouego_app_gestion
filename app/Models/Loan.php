<?php

namespace App\Models;

use App\Domain\LoanSchedule;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Loan extends Model
{
    protected $casts = [
        'financed_amount' => 'integer',
        'monthly_amount' => 'integer',
        'months' => 'integer',
        'due_day' => 'integer',
    ];

    public function vehicle(): BelongsTo
    {
        return $this->belongsTo(Vehicle::class);
    }

    public function payments(): HasMany
    {
        return $this->hasMany(LoanPayment::class)->orderByDesc('period');
    }

    public function schedule(): LoanSchedule
    {
        return new LoanSchedule($this->first_period, $this->months, $this->monthly_amount, $this->due_day);
    }

    /** @return string[] */
    public function paidPeriods(): array
    {
        return $this->payments->pluck('period')->all();
    }

    public function isSettled(): bool
    {
        return $this->schedule()->isSettled($this->paidPeriods());
    }

    public function remaining(): int
    {
        return $this->schedule()->remaining($this->paidPeriods());
    }

    public function statusFor(string $period): ?string
    {
        return $this->schedule()->status($period, $this->paidPeriods(), now());
    }

    public function auditLabel(): string
    {
        return 'Financement '.($this->vehicle?->plate ?? '').' · '.$this->contract_no;
    }
}
