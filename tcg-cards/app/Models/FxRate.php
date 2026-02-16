<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class FxRate extends Model
{
    protected $fillable = ['base','quote','rate','captured_at'];

    protected $casts = [
        'rate' => 'float',
        'captured_at' => 'datetime',
    ];
}
