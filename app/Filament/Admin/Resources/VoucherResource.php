<?php

namespace App\Filament\Admin\Resources;

use App\Filament\Admin\Resources\VoucherResource\Pages;
use App\Models\Voucher;
use Filament\Actions;
use Filament\Resources\Resource;
use Filament\Tables;
use Filament\Tables\Table;

class VoucherResource extends Resource
{
    protected static ?string $model = Voucher::class;

    protected static string|\BackedEnum|null $navigationIcon = 'heroicon-o-ticket';

    protected static string|\UnitEnum|null $navigationGroup = 'Network Management';

    protected static ?string $navigationLabel = 'Hotspot Vouchers';

    public static function canCreate(): bool
    {
        return false; // created in batches via the Generate action
    }

    public static function table(Table $table): Table
    {
        return $table
            ->defaultSort('created_at', 'desc')
            ->columns([
                Tables\Columns\TextColumn::make('code')
                    ->searchable()
                    ->copyable()
                    ->weight('bold'),
                Tables\Columns\TextColumn::make('package.name')
                    ->label('Package')
                    ->toggleable(),
                Tables\Columns\TextColumn::make('batch')
                    ->searchable()
                    ->toggleable(),
                Tables\Columns\TextColumn::make('price')
                    ->money('KES')
                    ->sortable(),
                Tables\Columns\TextColumn::make('validity_days')
                    ->label('Valid (days)')
                    ->sortable(),
                Tables\Columns\TextColumn::make('status')
                    ->badge()
                    ->color(fn (string $state): string => match ($state) {
                        'unused'   => 'success',
                        'used'     => 'gray',
                        'expired'  => 'warning',
                        'disabled' => 'danger',
                        default    => 'gray',
                    }),
                Tables\Columns\TextColumn::make('used_by')
                    ->placeholder('—')
                    ->toggleable(),
                Tables\Columns\TextColumn::make('used_at')
                    ->dateTime()
                    ->placeholder('—')
                    ->toggleable(),
            ])
            ->filters([
                Tables\Filters\SelectFilter::make('status')
                    ->options([
                        'unused'   => 'Unused',
                        'used'     => 'Used',
                        'expired'  => 'Expired',
                        'disabled' => 'Disabled',
                    ]),
                Tables\Filters\SelectFilter::make('batch')
                    ->options(fn () => Voucher::query()->whereNotNull('batch')->distinct()->pluck('batch', 'batch')->all()),
            ])
            ->actions([
                Actions\DeleteAction::make()
                    ->visible(fn (Voucher $record): bool => $record->status === 'unused'),
            ])
            ->bulkActions([]);
    }

    public static function getPages(): array
    {
        return [
            'index' => Pages\ListVouchers::route('/'),
        ];
    }
}
