<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class Card extends Model
{
    protected $fillable = [
        'game','name','description','card_type','race','attribute','level','atk','def','image_url','image_url_small','image_url_cropped','passcode',
    ];

    public function printings()
    {
        return $this->hasMany(Printing::class);
    }

    public function translations()
    {
        return $this->hasMany(CardTranslation::class, 'card_id');
    }

    public function translation(string $lang = 'es')
    {
        return $this->hasOne(CardTranslation::class, 'card_id')
            ->where('language', $lang);
    }

    
}
