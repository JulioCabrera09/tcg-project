<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class CardTranslation extends Model
{
    protected $table = 'card_translations';

    protected $fillable = [
        'card_id',
        'language',
        'name',
        'effect',
    ];

    public function card()
    {
        return $this->belongsTo(Card::class, 'card_id');
    }
}
