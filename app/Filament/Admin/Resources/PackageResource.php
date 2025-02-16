<?php

namespace App\Filament\Admin\Resources;

use App\Filament\Admin\Resources\PackageResource\Pages;
use App\Filament\Admin\Resources\PackageResource\RelationManagers;
use App\Models\Package;
use Filament\Forms;
use Filament\Forms\Form;
use Filament\Resources\Resource;
use Filament\Tables;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\SoftDeletingScope;

class PackageResource extends Resource
{
    protected static ?string $model = Package::class;

    protected static ?string $navigationIcon = 'heroicon-o-rectangle-stack';

    public static function form(Form $form): Form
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
            ->columns([
                Tables\Columns\TextColumn::make('name')
                    ->searchable()
                    ->sortable(),
                Tables\Columns\TextColumn::make('price')
                    ->money('KES')
                    ->sortable(),
                Tables\Columns\TextColumn::make('billing_cycle')
                    ->searchable(),
                Tables\Columns\TextColumn::make('download_speed')
                    ->suffix(' Mbps')
                    ->sortable(),
                Tables\Columns\TextColumn::make('upload_speed')
                    ->suffix(' Mbps')
                    ->sortable(),
                Tables\Columns\TextColumn::make('data_cap')
                    ->formatStateUsing(fn ($state) => $state ? number_format($state / 1024, 1) . ' GB' : 'Unlimited')
                    ->sortable(),
                Tables\Columns\TextColumn::make('throttle_speed')
                    ->suffix(' Mbps')
                    ->sortable(),
                Tables\Columns\IconColumn::make('burst_enabled')
                    ->boolean(),
                Tables\Columns\TextColumn::make('priority')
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
                    }),
                Tables\Columns\IconColumn::make('is_active')
                    ->boolean(),
            ])
            ->filters([
                //
            ])
            ->actions([
                Tables\Actions\EditAction::make(),
            ])
            ->bulkActions([
                Tables\Actions\BulkActionGroup::make([
                    Tables\Actions\DeleteBulkAction::make(),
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
