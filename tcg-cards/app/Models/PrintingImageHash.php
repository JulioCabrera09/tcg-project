<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class PrintingImageHash extends Model
{
    protected $fillable = [
        'printing_id',
        'phash',
        'phash_art',
        'algorithm',
        'image_url',
        'computed_at',
        'game',
        'bucket1',
        'bucket2',
    ];

    protected $casts = [
        'computed_at' => 'datetime',
    ];

    public function printing()
    {
        return $this->belongsTo(Printing::class);
    }
}
