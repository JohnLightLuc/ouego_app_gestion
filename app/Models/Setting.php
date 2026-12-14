<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Relations\BelongsTo;

class Setting extends Model
{
    protected $casts = ['effective_from' => 'immutable_date'];

    public function author(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }

    public function auditLabel(): string
    {
        return 'Paramètre '.$this->key;
    }
}
