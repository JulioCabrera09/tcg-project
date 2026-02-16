<?php

use Illuminate\Support\Facades\Route;
use App\Http\Controllers\Api\CardIdentifyController;
use App\Http\Controllers\Api\CardIdentifyImageController;
use App\Http\Controllers\YgoImageMatchController;
use App\Http\Controllers\Api\CardIdentifyArtController;
use App\Http\Controllers\CardScanController;


Route::post('/cards/identify', [CardIdentifyController::class, 'identify']);
Route::post('/cards/identify-image', [CardIdentifyImageController::class, 'identify']);
Route::post('/ygo/match-image', [YgoImageMatchController::class, 'match']);
Route::post('/cards/identify-art', [CardIdentifyArtController::class, 'identify']);
Route::post('/scan-card', [CardScanController::class, 'scan']);