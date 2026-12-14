<?php

namespace App\Models;

use App\Models\Concerns\Archivable;

class Quarry extends Model
{
    use Archivable;

    protected $casts = ['archived_at' => 'datetime'];

    public function auditLabel(): string
    {
        return 'Carrière '.$this->name;
    }
}
