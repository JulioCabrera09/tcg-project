<?php

namespace App\Filament\Admin\Resources\PriceSnapshots\Pages;

use App\Filament\Admin\Resources\PriceSnapshots\PriceSnapshotResource;
use Filament\Actions\EditAction;
use Filament\Resources\Pages\ViewRecord;

class ViewPriceSnapshot extends ViewRecord
{
    protected static string $resource = PriceSnapshotResource::class;

    protected function getHeaderActions(): array
    {
        return [
            EditAction::make(),
        ];
    }
}
