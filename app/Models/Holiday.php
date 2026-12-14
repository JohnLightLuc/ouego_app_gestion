<?php

namespace App\Models;

class Holiday extends Model
{
    protected $casts = ['date' => 'immutable_date'];

    public function auditLabel(): string
    {
        return 'Jour férié '.$this->label;
    }
}
