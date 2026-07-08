<?php

namespace App\Filament\Admin\Resources;

use App\Filament\Admin\Resources\MacBindingResource\Pages;
use App\Models\MacBinding;
use App\Services\MacBindingService;
use Filament\Actions;
use Filament\Notifications\Notification;
use Filament\Resources\Resource;
use Filament\Tables;
use Filament\Tables\Table;

class MacBindingResource extends Resource
{
    protected static ?string $model = MacBinding::class;

    protected static string|\BackedEnum|null $navigationIcon = 'heroicon-o-cpu-chip';

    protected static string|\UnitEnum|null $navigationGroup = 'Network Management';

    protected static ?string $navigationLabel = 'MAC Bindings';

    public static function canCreate(): bool
    {
        return false; // bound via the header action so RADIUS is provisioned
    }

    public static function table(Table $table): Table
    {
        return $table
            ->defaultSort('created_at', 'desc')
            ->columns([
                Tables\Columns\TextColumn::make('mac_address')
                    ->label('MAC')
                    ->searchable()
                    ->copyable()
                    ->weight('bold'),
                Tables\Columns\TextColumn::make('customer.name')
                    ->label('Customer')
                    ->placeholder('—')
                    ->searchable(),
                Tables\Columns\TextColumn::make('package.name')
                    ->label('Package')
                    ->placeholder('—'),
                Tables\Columns\TextColumn::make('description')
                    ->placeholder('—')
                    ->toggleable(),
                Tables\Columns\TextColumn::make('status')
                    ->badge()
                    ->color(fn (string $state): string => $state === 'active' ? 'success' : 'danger'),
                Tables\Columns\TextColumn::make('last_seen')
                    ->dateTime()
                    ->placeholder('never')
                    ->toggleable(),
            ])
            ->filters([
                Tables\Filters\SelectFilter::make('status')
                    ->options(['active' => 'Active', 'blocked' => 'Blocked']),
            ])
            ->actions([
                Actions\Action::make('block')
                    ->label('Block')
                    ->icon('heroicon-o-no-symbol')
                    ->color('danger')
                    ->requiresConfirmation()
                    ->visible(fn (MacBinding $record): bool => $record->status === 'active')
                    ->action(function (MacBinding $record) {
                        app(MacBindingService::class)->block($record);
                        Notification::make()->title('MAC blocked')->warning()->send();
                    }),
                Actions\Action::make('unbind')
                    ->label('Unbind')
                    ->icon('heroicon-o-trash')
                    ->color('danger')
                    ->requiresConfirmation()
                    ->action(function (MacBinding $record) {
                        app(MacBindingService::class)->unbind($record);
                        Notification::make()->title('MAC unbound')->success()->send();
                    }),
            ])
            ->bulkActions([]);
    }

    public static function getPages(): array
    {
        return [
            'index' => Pages\ListMacBindings::route('/'),
        ];
    }
}
