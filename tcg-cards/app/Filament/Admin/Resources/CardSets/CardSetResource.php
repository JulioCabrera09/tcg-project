<?php

namespace App\Filament\Admin\Resources\CardSets;

use App\Filament\Admin\Resources\CardSets\Pages\CreateCardSet;
use App\Filament\Admin\Resources\CardSets\Pages\EditCardSet;
use App\Filament\Admin\Resources\CardSets\Pages\ListCardSets;
use App\Filament\Admin\Resources\CardSets\Schemas\CardSetForm;
use App\Filament\Admin\Resources\CardSets\Tables\CardSetsTable;
use App\Models\CardSet;
use BackedEnum;
use Filament\Resources\Resource;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;
use Filament\Tables;
use Filament\Tables\Table;
use Filament\Forms;

class CardSetResource extends Resource
{
    protected static ?string $model = CardSet::class;

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedRectangleStack;

    protected static ?string $recordTitleAttribute = 'CardSet';

    public static function form(Schema $schema): Schema
    {
        return $schema->schema([
            Forms\Components\TextInput::make('game')->required(),
            Forms\Components\TextInput::make('name')->required(),
            Forms\Components\TextInput::make('code'),
            Forms\Components\DatePicker::make('release_date'),
        ]);
    }

    public static function table(Table $table): Table
    {
        return $table
            ->columns([
                Tables\Columns\TextColumn::make('id')->sortable(),
                Tables\Columns\TextColumn::make('game')->badge()->sortable()->searchable(),
                Tables\Columns\TextColumn::make('name')->searchable()->sortable()->wrap(),
                Tables\Columns\TextColumn::make('release_date')->date()->sortable(),
                Tables\Columns\TextColumn::make('created_at')->dateTime()->sortable()->toggleable(isToggledHiddenByDefault: true),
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
            'index' => ListCardSets::route('/'),
            'create' => CreateCardSet::route('/create'),
            'edit' => EditCardSet::route('/{record}/edit'),
        ];
    }
}
