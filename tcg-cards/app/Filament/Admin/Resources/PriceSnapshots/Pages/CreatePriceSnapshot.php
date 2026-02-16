<?php

namespace App\Filament\Admin\Resources\PriceSnapshots\Pages;

use App\Filament\Admin\Resources\PriceSnapshots\PriceSnapshotResource;
use Filament\Resources\Pages\CreateRecord;

class CreatePriceSnapshot extends CreateRecord
{
    protected static string $resource = PriceSnapshotResource::class;
}
