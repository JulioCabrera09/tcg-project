<?php

namespace App\Filament\Admin\Resources\Printings\Pages;

use App\Filament\Admin\Resources\Printings\PrintingResource;
use Filament\Actions\DeleteAction;
use Filament\Resources\Pages\EditRecord;

class EditPrinting extends EditRecord
{
    protected static string $resource = PrintingResource::class;

    protected function getHeaderActions(): array
    {
        return [
            DeleteAction::make(),
        ];
    }
}
