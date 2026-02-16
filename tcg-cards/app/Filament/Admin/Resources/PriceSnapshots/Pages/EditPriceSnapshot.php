<?php

namespace App\Filament\Admin\Resources\PriceSnapshots\Pages;

use App\Filament\Admin\Resources\PriceSnapshots\PriceSnapshotResource;
use Filament\Actions\DeleteAction;
use Filament\Actions\ViewAction;
use Filament\Resources\Pages\EditRecord;

class EditPriceSnapshot extends EditRecord
{
    protected static string $resource = PriceSnapshotResource::class;

    protected function getHeaderActions(): array
    {
        return [
            ViewAction::make(),
            DeleteAction::make(),
        ];
    }
}
