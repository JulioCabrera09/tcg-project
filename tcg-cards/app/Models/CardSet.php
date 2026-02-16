<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class CardSet extends Model
{
    protected $table = 'card_sets';

    protected $fillable = ['game','name','code','release_date'];

    public function printings()
    {
        return $this->hasMany(Printing::class);
    }
}
