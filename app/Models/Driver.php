<?php

namespace App\Models;

use App\Models\Concerns\Archivable;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;

class Driver extends Model
{
    use Archivable;

    public const PAY_MODES = ['recette' => 'Recette', 'appro' => 'Approvisionnement'];

    protected $casts = [
        'license_expires_on' => 'immutable_date',
        'is_active' => 'boolean',
        'archived_at' => 'datetime',
    ];

    public function vehicle(): HasOne
    {
        return $this->hasOne(Vehicle::class);
    }

    public function trips(): HasMany
    {
        return $this->hasMany(Trip::class);
    }

    public function truckDays(): HasMany
    {
        return $this->hasMany(TruckDay::class);
    }

    public function allowances(): HasMany
    {
        return $this->hasMany(SupplyAllowance::class);
    }

    public function payments(): HasMany
    {
        return $this->hasMany(DriverPayment::class);
    }

    public function auditLabel(): string
    {
        return 'Chauffeur '.$this->name;
    }
}
