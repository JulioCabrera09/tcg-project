<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class PriceSource extends Model
{
    protected $fillable = [
        'key',
        'name',
        'currency',
        'enabled',
    ];
}
