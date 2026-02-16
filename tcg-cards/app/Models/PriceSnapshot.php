<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class PriceSnapshot extends Model
{
    protected $fillable = [
        'printing_id',
        'price_source_id',
        'price',
        'currency',
        'low',
        'mid',
        'high',
        'captured_at'
    ];
    
    protected $casts = ['captured_at' => 'datetime'];

    public function priceSource()
    {
        return $this->belongsTo(PriceSource::class);
    }

    public function printing()
    {
        return $this->belongsTo(\App\Models\Printing::class);
    }
}
