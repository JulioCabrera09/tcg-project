<?php

namespace App\Filament\Admin\Resources\Cards;

use App\Filament\Admin\Resources\Cards\Pages\CreateCard;
use App\Filament\Admin\Resources\Cards\Pages\EditCard;
use App\Filament\Admin\Resources\Cards\Pages\ListCards;
use App\Filament\Admin\Resources\Cards\Schemas\CardForm;
use App\Filament\Admin\Resources\Cards\Tables\CardsTable;
use App\Models\Card;
use BackedEnum;
use Filament\Resources\Resource;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;
use Filament\Tables;
use Filament\Tables\Table;
use Filament\Forms;

class CardResource extends Resource
{
    protected static ?string $model = Card::class;

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedRectangleStack;

    protected static ?string $recordTitleAttribute = 'Card';

    public static function form(Schema $schema): Schema
    {
        return $schema->schema([
            Forms\Components\TextInput::make('game')->required(),
            Forms\Components\TextInput::make('name')->required(),
            Forms\Components\Textarea::make('description')->rows(8)->columnSpanFull(),
            Forms\Components\TextInput::make('card_type'),
            Forms\Components\TextInput::make('race'),
            Forms\Components\TextInput::make('attribute'),
            Forms\Components\TextInput::make('level')->numeric(),
            Forms\Components\TextInput::make('atk')->numeric(),
            Forms\Components\TextInput::make('def')->numeric(),
            Forms\Components\TextInput::make('image_url')->url()->columnSpanFull(),
        ]);
    }

    public static function table(Table $table): Table
    {
        return $table
            ->columns([
                Tables\Columns\TextColumn::make('id')->sortable(),
                Tables\Columns\TextColumn::make('game')->badge()->sortable()->searchable(),
                Tables\Columns\ImageColumn::make('image_url')
                    ->label('Img')
                    ->circular(),
                Tables\Columns\TextColumn::make('name')->searchable()->sortable()->wrap(),
                Tables\Columns\TextColumn::make('card_type')->badge()->sortable()->toggleable(),
                Tables\Columns\TextColumn::make('atk')->sortable()->toggleable(),
                Tables\Columns\TextColumn::make('def')->sortable()->toggleable(),
            ]);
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
            'index' => ListCards::route('/'),
            'create' => CreateCard::route('/create'),
            'edit' => EditCard::route('/{record}/edit'),
        ];
    }
}
