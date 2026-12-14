<?php

namespace App\Models;

use App\Models\Concerns\Archivable;

class FeeType extends Model
{
    use Archivable;

    protected $casts = ['archived_at' => 'datetime', 'default_amount' => 'integer'];

    public function auditLabel(): string
    {
        return 'Type de frais '.$this->label;
    }
}
