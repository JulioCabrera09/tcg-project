<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

Schema::create('card_translations', function (Blueprint $table) {
    $table->id();
    $table->unsignedBigInteger('card_id');
    $table->string('language', 5); // es, en, jp
    $table->string('name');
    $table->text('effect')->nullable();
    $table->timestamps();

    $table->unique(['card_id', 'language']);
});
