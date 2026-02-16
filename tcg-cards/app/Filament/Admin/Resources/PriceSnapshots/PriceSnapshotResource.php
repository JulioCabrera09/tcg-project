<?php

namespace App\Filament\Admin\Resources\PriceSnapshots;

use App\Filament\Admin\Resources\PriceSnapshots\Pages\CreatePriceSnapshot;
use App\Filament\Admin\Resources\PriceSnapshots\Pages\EditPriceSnapshot;
use App\Filament\Admin\Resources\PriceSnapshots\Pages\ListPriceSnapshots;
use App\Filament\Admin\Resources\PriceSnapshots\Pages\ViewPriceSnapshot;
use App\Filament\Admin\Resources\PriceSnapshots\Schemas\PriceSnapshotForm;
use App\Filament\Admin\Resources\PriceSnapshots\Schemas\PriceSnapshotInfolist;
use App\Filament\Admin\Resources\PriceSnapshots\Tables\PriceSnapshotsTable;
use App\Models\PriceSnapshot;
use BackedEnum;
use Filament\Resources\Resource;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;
use Filament\Tables;
use Filament\Tables\Table;

class PriceSnapshotResource extends Resource
{
    protected static ?string $model = PriceSnapshot::class;

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedRectangleStack;

    protected static ?string $recordTitleAttribute = 'PriceSnapshot';

    public static function form(Schema $schema): Schema
    {
        return PriceSnapshotForm::configure($schema);
    }

    public static function infolist(Schema $schema): Schema
    {
        return PriceSnapshotInfolist::configure($schema);
    }

    public static function table(Table $table): Table
    {
        return $table
            ->columns([
                Tables\Columns\TextColumn::make('id')->sortable(),

                Tables\Columns\TextColumn::make('printing.set_code')
                    ->label('Set Code')
                    ->searchable()
                    ->sortable(),

                Tables\Columns\TextColumn::make('printing.card.name')
                    ->label('Card')
                    ->searchable()
                    ->wrap()
                    ->limit(50),

                Tables\Columns\TextColumn::make('priceSource.name')
                    ->label('Source')
                    ->badge()
                    ->sortable(),

                Tables\Columns\TextColumn::make('price')
                    ->money(fn ($record) => $record->currency)
                    ->sortable(),

                Tables\Columns\TextColumn::make('currency')
                    ->badge()
                    ->toggleable(),

                Tables\Columns\TextColumn::make('captured_at')
                    ->dateTime()
                    ->sortable(),

                Tables\Columns\TextColumn::make('created_at')
                    ->dateTime()
                    ->toggleable(isToggledHiddenByDefault: true),
            ])
            ->defaultSort('captured_at', 'desc');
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
            'index' => ListPriceSnapshots::route('/'),
            'view' => ViewPriceSnapshot::route('/{record}'),
        ];
    }
}
