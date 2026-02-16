<?php

namespace App\Filament\Admin\Resources\CardSets\Pages;

use App\Filament\Admin\Resources\CardSets\CardSetResource;
use Filament\Resources\Pages\CreateRecord;

class CreateCardSet extends CreateRecord
{
    protected static string $resource = CardSetResource::class;
}
