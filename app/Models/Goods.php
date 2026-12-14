<?php

namespace App\Models;

use App\Models\Concerns\Archivable;

class Goods extends Model
{
    use Archivable;

    public const FUEL_CATEGORIES = ['sable' => 'Sable', 'gravier' => 'Gravier', 'ciment_fer' => 'Ciment et fer'];

    public const UNITS = ['tonne', 'm³', 'sac', 'barre'];

    protected $table = 'goods';

    protected $casts = ['archived_at' => 'datetime'];

    public function auditLabel(): string
    {
        return 'Marchandise '.$this->label;
    }
}
