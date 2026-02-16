<?php

namespace App\Filament\Admin\Resources\Printings;

use App\Filament\Admin\Resources\Printings\Pages\CreatePrinting;
use App\Filament\Admin\Resources\Printings\Pages\EditPrinting;
use App\Filament\Admin\Resources\Printings\Pages\ListPrintings;
use App\Filament\Admin\Resources\Printings\Schemas\PrintingForm;
use App\Filament\Admin\Resources\Printings\Tables\PrintingsTable;
use App\Models\Printing;
use BackedEnum;
use Filament\Resources\Resource;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;
use Filament\Tables;
use Filament\Tables\Table;
use Filament\Forms;

class PrintingResource extends Resource
{
    protected static ?string $model = Printing::class;

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedRectangleStack;

    protected static ?string $recordTitleAttribute = 'Printing';

    public static function form(Schema $schema): Schema
    {
        return PrintingForm::configure($schema);
    }

    public static function table(Table $table): Table
    {
        return $table
            ->columns([
                Tables\Columns\TextColumn::make('id')->sortable(),
                Tables\Columns\TextColumn::make('set_code')->searchable()->sortable(),
                Tables\Columns\TextColumn::make('rarity')->badge()->sortable()->toggleable(),
                Tables\Columns\TextColumn::make('language')->badge()->sortable()->toggleable(),
                Tables\Columns\TextColumn::make('card.name')->label('Card')->searchable()->wrap(),
                Tables\Columns\TextColumn::make('set.name')->label('Set')->searchable()->wrap(),
                Tables\Columns\ImageColumn::make('image_url')->label('Img')->circular(),
            ])
            ->defaultSort('id', 'desc');
    }

    public static function getRelations(): array
    {
        return [
            //
        ];
    }

    public static function getPages(): array
    {
        return [
            'index' => ListPrintings::route('/'),
            'create' => CreatePrinting::route('/create'),
            'edit' => EditPrinting::route('/{record}/edit'),
        ];
    }
}
