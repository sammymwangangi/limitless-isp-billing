<?php

namespace App\Filament\Admin\Resources;

use App\Filament\Admin\Resources\IpPoolResource\Pages;
use App\Models\IpPool;
use Filament\Forms;
use Filament\Schemas\Schema;
use Filament\Resources\Resource;
use Filament\Actions;
use Filament\Tables;
use Filament\Tables\Table;

class IpPoolResource extends Resource
{
    protected static ?string $model = IpPool::class;

    protected static string|\BackedEnum|null $navigationIcon = 'heroicon-o-globe-alt';
    protected static string|\UnitEnum|null $navigationGroup = 'Network Management';

    public static function form(Schema $form): Schema
    {
        return $form
            ->schema([
                Forms\Components\Section::make('Pool Configuration')
                    ->schema([
                        Forms\Components\Select::make('router_id')
                            ->relationship('router', 'name')
                            ->required()
                            ->searchable(),
                        Forms\Components\TextInput::make('name')
                            ->required()
                            ->maxLength(255),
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
                                'active' => 'Active',
                                'full' => 'Full',
                                'inactive' => 'Inactive',
                            ])
                            ->default('active'),
                    ])->columns(2),

                Forms\Components\Section::make('Network Configuration')
                    ->schema([
                        Forms\Components\TextInput::make('network')
                            ->required()
                            ->maxLength(255)
                            ->ipv4()
                            ->label('Network Address'),
                        Forms\Components\TextInput::make('netmask')
                            ->required()
                            ->maxLength(255)
                            ->ipv4(),
                        Forms\Components\TextInput::make('gateway')
                            ->required()
                            ->maxLength(255)
                            ->ipv4(),
                        Forms\Components\TextInput::make('range_start')
                            ->required()
                            ->maxLength(255)
                            ->ipv4(),
                        Forms\Components\TextInput::make('range_end')
                            ->required()
                            ->maxLength(255)
                            ->ipv4(),
                    ])->columns(2),

                Forms\Components\Section::make('Additional Information')
                    ->schema([
                        Forms\Components\Textarea::make('description')
                            ->maxLength(65535)
                            ->columnSpanFull(),
                    ]),
            ]);
    }

    public static function table(Table $table): Table
    {
        return $table
            ->columns([
                Tables\Columns\TextColumn::make('router.name')
                    ->searchable()
                    ->sortable(),
                Tables\Columns\TextColumn::make('name')
                    ->searchable(),
                Tables\Columns\TextColumn::make('network')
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
                        'active' => 'success',
                        'full' => 'warning',
                        'inactive' => 'danger',
                    }),
                Tables\Columns\TextColumn::make('used_ips_count')
                    ->counts('ipAddresses')
                    ->label('Used IPs'),
            ])
            ->filters([
                Tables\Filters\SelectFilter::make('router')
                    ->relationship('router', 'name'),
                Tables\Filters\SelectFilter::make('type')
                    ->options([
                        'dynamic' => 'Dynamic',
                        'static' => 'Static',
                    ]),
                Tables\Filters\SelectFilter::make('status')
                    ->options([
                        'active' => 'Active',
                        'full' => 'Full',
                        'inactive' => 'Inactive',
                    ]),
            ])
            ->actions([
                Actions\ViewAction::make(),
                Actions\EditAction::make(),
                Actions\Action::make('view_ips')
                    ->url(fn (IpPool $record): string => route('filament.admin.resources.ip-addresses.index', ['pool' => $record->id]))
                    ->icon('heroicon-o-server')
                    ->label('View IPs'),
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
            'index' => Pages\ListIpPools::route('/'),
            'create' => Pages\CreateIpPool::route('/create'),
            'view' => Pages\ViewIpPool::route('/{record}'),
            'edit' => Pages\EditIpPool::route('/{record}/edit'),
        ];
    }
}
