<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class Printing extends Model
{
    protected $fillable = [
        'card_id','card_set_id','set_code','rarity','language','edition','image_url','source_ids','game'
    ];

    protected $casts = [
        'source_ids' => 'array',
    ];

    public function card()
    {
        return $this->belongsTo(Card::class);
    }

    public function set()
    {
        return $this->belongsTo(CardSet::class, 'card_set_id');
    }

    public function priceSnapshots()
    {
        return $this->hasMany(PriceSnapshot::class);
    }

    public function imageHash()
    {
        return $this->hasOne(\App\Models\PrintingImageHash::class);
    }

}
