<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class YgoArtDuplicate extends Model
{
    protected $table = 'ygo_art_duplicates';

    protected $fillable = [
        'printing_id',
        'duplicate_printing_id',
        'distance',
    ];
}
