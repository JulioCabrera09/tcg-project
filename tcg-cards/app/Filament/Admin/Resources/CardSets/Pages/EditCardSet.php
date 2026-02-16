<?php

namespace App\Filament\Admin\Resources\CardSets\Pages;

use App\Filament\Admin\Resources\CardSets\CardSetResource;
use Filament\Actions\DeleteAction;
use Filament\Resources\Pages\EditRecord;

class EditCardSet extends EditRecord
{
    protected static string $resource = CardSetResource::class;

    protected function getHeaderActions(): array
    {
        return [
            DeleteAction::make(),
        ];
    }
}
