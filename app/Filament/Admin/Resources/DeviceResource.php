<?php

namespace App\Filament\Admin\Resources;

use App\Filament\Admin\Resources\DeviceResource\Pages;
use App\Models\Device;
use Filament\Forms;
use Filament\Schemas\Schema;
use Filament\Resources\Resource;
use Filament\Actions;
use Filament\Tables;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\SoftDeletingScope;

class DeviceResource extends Resource
{
    protected static ?string $model = Device::class;

    protected static string|\BackedEnum|null $navigationIcon = 'heroicon-o-computer-desktop';
    protected static string|\UnitEnum|null $navigationGroup = 'Network Management';

    public static function form(Schema $form): Schema
    {
        return $form
            ->schema([
                Forms\Components\Section::make('Device Details')
                    ->schema([
                        Forms\Components\Select::make('customer_id')
                            ->relationship('customer', 'name')
                            ->required()
                            ->searchable(),
                        Forms\Components\Select::make('router_id')
                            ->relationship('router', 'name')
                            ->required()
                            ->searchable(),
                        Forms\Components\TextInput::make('mac_address')
                            ->required()
                            ->maxLength(255)
                            ->regex('/^([0-9A-Fa-f]{2}[:-]){5}([0-9A-Fa-f]{2})$/')
                            ->helperText('Format: XX:XX:XX:XX:XX:XX'),
                        Forms\Components\TextInput::make('hostname')
                            ->maxLength(255),
                    ])->columns(2),

                Forms\Components\Section::make('Device Configuration')
                    ->schema([
                        Forms\Components\Select::make('type')
                            ->required()
                            ->options([
                                'router' => 'Router',
                                'switch' => 'Switch',
                                'access-point' => 'Access Point',
                                'cpe' => 'CPE',
                            ]),
                        Forms\Components\TextInput::make('model')
                            ->maxLength(255),
                        Forms\Components\Select::make('auth_type')
                            ->required()
                            ->options([
                                'pppoe' => 'PPPoE',
                                'hotspot' => 'Hotspot',
                            ])
                            ->default('pppoe'),
                        Forms\Components\TextInput::make('username')
                            ->required()
                            ->maxLength(255)
                            ->unique(ignoreRecord: true),
                        Forms\Components\TextInput::make('password')
                            ->required()
                            ->password()
                            ->maxLength(255)
                            ->dehydrateStateUsing(fn ($state) => $state),
                    ])->columns(2),

                Forms\Components\Section::make('Status Information')
                    ->schema([
                        Forms\Components\Select::make('status')
                            ->required()
                            ->options([
                                'active' => 'Active',
                                'suspended' => 'Suspended',
                                'blacklisted' => 'Blacklisted',
                            ])
                            ->default('active'),
                        Forms\Components\TextInput::make('ip_address')
                            ->maxLength(255)
                            ->ipv4(),
                    ])->columns(2),
            ]);
    }

    public static function table(Table $table): Table
    {
        return $table
            ->columns([
                Tables\Columns\TextColumn::make('customer.name')
                    ->searchable()
                    ->sortable(),
                Tables\Columns\TextColumn::make('router.name')
                    ->searchable()
                    ->sortable(),
                Tables\Columns\TextColumn::make('mac_address')
                    ->searchable(),
                Tables\Columns\TextColumn::make('ip_address')
                    ->searchable(),
                Tables\Columns\TextColumn::make('type')
                    ->badge()
                    ->color(fn (string $state): string => match ($state) {
                        'router' => 'primary',
                        'switch' => 'success',
                        'access-point' => 'warning',
                        'cpe' => 'info',
                        default => 'gray',
                    }),
                Tables\Columns\TextColumn::make('auth_type')
                    ->badge(),
                Tables\Columns\TextColumn::make('status')
                    ->badge()
                    ->color(fn (string $state): string => match ($state) {
                        'active' => 'success',
                        'suspended' => 'warning',
                        'blacklisted' => 'danger',
                    }),
                Tables\Columns\TextColumn::make('last_seen')
                    ->dateTime()
                    ->sortable(),
            ])
            ->filters([
                Tables\Filters\SelectFilter::make('type')
                    ->options([
                        'router' => 'Router',
                        'switch' => 'Switch',
                        'access-point' => 'Access Point',
                        'cpe' => 'CPE',
                    ]),
                Tables\Filters\SelectFilter::make('auth_type')
                    ->options([
                        'pppoe' => 'PPPoE',
                        'hotspot' => 'Hotspot',
                    ]),
                Tables\Filters\SelectFilter::make('status')
                    ->options([
                        'active' => 'Active',
                        'suspended' => 'Suspended',
                        'blacklisted' => 'Blacklisted',
                    ]),
            ])
            ->actions([
                Actions\ViewAction::make(),
                Actions\EditAction::make(),
                Actions\Action::make('suspend')
                    ->action(fn (Device $record) => $record->update(['status' => 'suspended']))
                    ->requiresConfirmation()
                    ->color('warning')
                    ->icon('heroicon-o-pause')
                    ->visible(fn (Device $record) => $record->status === 'active'),
                Actions\Action::make('activate')
                    ->action(fn (Device $record) => $record->update(['status' => 'active']))
                    ->requiresConfirmation()
                    ->color('success')
                    ->icon('heroicon-o-play')
                    ->visible(fn (Device $record) => $record->status !== 'active'),
            ])
            ->bulkActions([
                Actions\BulkActionGroup::make([
                    Actions\DeleteBulkAction::make(),
                ]),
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
            'index' => Pages\ListDevices::route('/'),
            'create' => Pages\CreateDevice::route('/create'),
            'view' => Pages\ViewDevice::route('/{record}'),
            'edit' => Pages\EditDevice::route('/{record}/edit'),
        ];
    }
}
