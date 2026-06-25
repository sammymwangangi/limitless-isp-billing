<?php

namespace App\Filament\Admin\Resources;

use App\Filament\Admin\Resources\PackageResource\Pages;
use App\Filament\Admin\Resources\PackageResource\RelationManagers;
use App\Models\Package;
use Filament\Forms;
use Filament\Schemas\Schema;
use Filament\Resources\Resource;
use Filament\Actions;
use Filament\Tables;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\SoftDeletingScope;
use Filament\Support\Enums\FontWeight;
use Filament\Support\Enums\TextSize;
use Filament\Tables\Columns\Layout\Stack;
use Filament\Tables\Columns\Layout\Panel;
use Filament\Tables\Columns\Layout\Grid;
use Filament\Tables\Columns\Layout\Divider;

class PackageResource extends Resource
{
    protected static ?string $model = Package::class;

    protected static string|\BackedEnum|null $navigationIcon = 'heroicon-o-queue-list';

    protected static string|\UnitEnum|null $navigationGroup = 'Client Services';

    public static function form(Schema $form): Schema
    {
        return $form
            ->schema([
                Forms\Components\Section::make('Package Details')
                    ->schema([
                        Forms\Components\TextInput::make('name')
                            ->required()
                            ->maxLength(255),
                        Forms\Components\Textarea::make('description')
                            ->maxLength(65535)
                            ->columnSpanFull(),
                        Forms\Components\TextInput::make('price')
                            ->required()
                            ->numeric()
                            ->prefix('Ksh '),
                        Forms\Components\TextInput::make('billing_cycle')
                            ->required(),
                        Forms\Components\Textarea::make('features')
                            ->columnSpanFull(),
                        Forms\Components\Toggle::make('is_active')
                            ->required(),
                    ])->columns(2),

                Forms\Components\Section::make('Bandwidth Management')
                    ->schema([
                        Forms\Components\TextInput::make('download_speed')
                            ->required()
                            ->numeric()
                            ->suffix('Mbps')
                            ->default(10)
                            ->helperText('Download speed in Mbps'),
                        Forms\Components\TextInput::make('upload_speed')
                            ->required()
                            ->numeric()
                            ->suffix('Mbps')
                            ->default(5)
                            ->helperText('Upload speed in Mbps'),
                        Forms\Components\TextInput::make('data_cap')
                            ->numeric()
                            ->suffix('MB')
                            ->nullable()
                            ->helperText('Monthly data cap in MB (leave empty for unlimited)'),
                        Forms\Components\TextInput::make('throttle_speed')
                            ->required()
                            ->numeric()
                            ->suffix('Mbps')
                            ->default(1)
                            ->helperText('Speed after data cap is reached'),
                    ])->columns(2),

                Forms\Components\Section::make('Advanced Settings')
                    ->schema([
                        Forms\Components\Toggle::make('burst_enabled')
                            ->helperText('Allow temporary speed bursts')
                            ->default(false),
                        Forms\Components\Select::make('priority')
                            ->options([
                                1 => 'Highest',
                                2 => 'High',
                                3 => 'Above Normal',
                                4 => 'Normal',
                                5 => 'Below Normal',
                                6 => 'Low',
                                7 => 'Lower',
                                8 => 'Lowest',
                            ])
                            ->default(4)
                            ->helperText('Traffic priority level'),
                    ])->columns(2),
            ]);
    }

    public static function table(Table $table): Table
    {
        return $table
            ->contentGrid([
                'md' => 2,
                'lg' => 3,
            ])
            ->columns([
                Tables\Columns\Layout\Stack::make([
                    Tables\Columns\Layout\Panel::make([
                        Tables\Columns\Layout\Stack::make([
                            Tables\Columns\TextColumn::make('name')
                                ->size(TextSize::Large)
                                ->weight(FontWeight::Bold)
                                ->searchable()
                                ->sortable(),
                            Tables\Columns\TextColumn::make('description')
                                ->limit(100),
                            Tables\Columns\TextColumn::make('price')
                                ->money('KES')
                                ->size(TextSize::Large)
                                ->weight(FontWeight::Bold)
                                ->color('success')
                                ->sortable(),
                            Tables\Columns\TextColumn::make('billing_cycle')
                                ->badge()
                                ->color('gray'),
                        ]),
                    ])->collapsible(false),
                    
                    Tables\Columns\Layout\Panel::make([
                        Tables\Columns\Layout\Grid::make(2)
                            ->schema([
                                Tables\Columns\Layout\Stack::make([
                                    Tables\Columns\TextColumn::make('download_speed')
                                        ->label('Download')
                                        ->icon('heroicon-o-arrow-down')
                                        ->iconColor('danger')
                                        ->suffix(' Mbps')
                                        ->alignCenter()
                                        ->sortable(),
                                    Tables\Columns\TextColumn::make('upload_speed')
                                        ->label('Upload')
                                        ->icon('heroicon-o-arrow-up')
                                        ->iconColor('success')
                                        ->suffix(' Mbps')
                                        ->alignCenter()
                                        ->sortable(),
                                ]),
                                Tables\Columns\Layout\Stack::make([
                                    Tables\Columns\TextColumn::make('data_cap')
                                        ->label('Data Limit')
                                        ->icon('heroicon-o-chart-bar')
                                        ->iconColor('primary')
                                        ->description('Monthly Cap')
                                        ->formatStateUsing(fn ($state) => $state ? number_format($state / 1024, 1) . ' GB' : 'Unlimited')
                                        ->alignCenter()
                                        ->sortable(),
                                    Tables\Columns\TextColumn::make('throttle_speed')
                                        ->label('Throttled To')
                                        ->icon('heroicon-o-arrow-trending-down')
                                        ->iconColor('warning')
                                        ->description('After Cap')
                                        ->suffix(' Mbps')
                                        ->alignCenter()
                                        ->sortable(),
                                ]),
                            ]),
                    ])->collapsible(false),

                    Tables\Columns\Layout\Panel::make([
                        Tables\Columns\Layout\Stack::make([
                            Tables\Columns\Layout\Grid::make(3)
                                ->schema([
                                    Tables\Columns\IconColumn::make('burst_enabled')
                                        ->label('Burst')
                                        ->boolean()
                                        ->alignCenter(),
                                    Tables\Columns\TextColumn::make('priority')
                                        ->badge()
                                        ->color('warning')
                                        ->formatStateUsing(fn ($state) => match($state) {
                                            1 => 'Highest',
                                            2 => 'High',
                                            3 => 'Above Normal',
                                            4 => 'Normal',
                                            5 => 'Below Normal',
                                            6 => 'Low',
                                            7 => 'Lower',
                                            8 => 'Lowest',
                                            default => 'Unknown',
                                        })
                                        ->alignCenter(),
                                    Tables\Columns\IconColumn::make('is_active')
                                        ->label('Active')
                                        ->boolean()
                                        ->alignCenter(),
                                ]),
                        ]),
                    ])->collapsible(false),
                ]),
            ])
            ->filters([
                //
            ])
            ->actions([
                Actions\EditAction::make()
                    ->iconButton(),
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
            'index' => Pages\ListPackages::route('/'),
            'create' => Pages\CreatePackage::route('/create'),
            'edit' => Pages\EditPackage::route('/{record}/edit'),
        ];
    }
}
