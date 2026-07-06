<?php

namespace App\Filament\Admin\Resources;

use App\Filament\Admin\Resources\IpAddressResource\Pages;
use App\Models\IpAddress;
use Filament\Forms;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Schema;
use Filament\Resources\Resource;
use Filament\Actions;
use Filament\Tables;
use Filament\Tables\Table;

class IpAddressResource extends Resource
{
    protected static ?string $model = IpAddress::class;

    protected static string|\BackedEnum|null $navigationIcon = 'heroicon-o-server';
    protected static string|\UnitEnum|null $navigationGroup = 'Network Management';
    protected static bool $shouldRegisterNavigation = false;

    public static function form(Schema $form): Schema
    {
        return $form
            ->schema([
                Section::make('IP Address Details')
                    ->schema([
                        Forms\Components\Select::make('ip_pool_id')
                            ->relationship('ipPool', 'name')
                            ->required()
                            ->searchable(),
                        Forms\Components\Select::make('device_id')
                            ->relationship('device', 'hostname')
                            ->searchable()
                            ->nullable(),
                        Forms\Components\TextInput::make('address')
                            ->required()
                            ->maxLength(255)
                            ->ipv4(),
                        Forms\Components\Select::make('type')
                            ->required()
                            ->options([
                                'dynamic' => 'Dynamic',
                                'static' => 'Static',
                            ])
                            ->default('dynamic'),
                        Forms\Components\Select::make('status')
                            ->required()
                            ->options([
                                'assigned' => 'Assigned',
                                'available' => 'Available',
                                'reserved' => 'Reserved',
                            ])
                            ->default('available'),
                        Forms\Components\DateTimePicker::make('lease_start')
                            ->nullable(),
                        Forms\Components\DateTimePicker::make('lease_end')
                            ->nullable(),
                    ])->columns(2),
            ]);
    }

    public static function table(Table $table): Table
    {
        return $table
            ->columns([
                Tables\Columns\TextColumn::make('ipPool.name')
                    ->searchable()
                    ->sortable(),
                Tables\Columns\TextColumn::make('address')
                    ->searchable(),
                Tables\Columns\TextColumn::make('device.hostname')
                    ->searchable(),
                Tables\Columns\TextColumn::make('type')
                    ->badge()
                    ->color(fn (string $state): string => match ($state) {
                        'dynamic' => 'info',
                        'static' => 'success',
                    }),
                Tables\Columns\TextColumn::make('status')
                    ->badge()
                    ->color(fn (string $state): string => match ($state) {
                        'assigned' => 'success',
                        'available' => 'info',
                        'reserved' => 'warning',
                    }),
                Tables\Columns\TextColumn::make('lease_start')
                    ->dateTime()
                    ->sortable(),
                Tables\Columns\TextColumn::make('lease_end')
                    ->dateTime()
                    ->sortable(),
            ])
            ->filters([
                Tables\Filters\SelectFilter::make('ip_pool')
                    ->relationship('ipPool', 'name'),
                Tables\Filters\SelectFilter::make('type')
                    ->options([
                        'dynamic' => 'Dynamic',
                        'static' => 'Static',
                    ]),
                Tables\Filters\SelectFilter::make('status')
                    ->options([
                        'assigned' => 'Assigned',
                        'available' => 'Available',
                        'reserved' => 'Reserved',
                    ]),
            ])
            ->actions([
                Actions\ViewAction::make(),
                Actions\EditAction::make(),
                Actions\Action::make('release')
                    ->action(function (IpAddress $record) {
                        $record->update([
                            'device_id' => null,
                            'status' => 'available',
                            'lease_start' => null,
                            'lease_end' => null,
                        ]);
                    })
                    ->requiresConfirmation()
                    ->color('danger')
                    ->icon('heroicon-o-trash')
                    ->visible(fn (IpAddress $record) => $record->status === 'assigned'),
            ])
            ->bulkActions([
                Actions\BulkActionGroup::make([
                    Actions\DeleteBulkAction::make(),
                ]),
            ])
            ->defaultSort('address', 'asc');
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
            'index' => Pages\ListIpAddresses::route('/'),
            'create' => Pages\CreateIpAddress::route('/create'),
            'view' => Pages\ViewIpAddress::route('/{record}'),
            'edit' => Pages\EditIpAddress::route('/{record}/edit'),
        ];
    }
}
