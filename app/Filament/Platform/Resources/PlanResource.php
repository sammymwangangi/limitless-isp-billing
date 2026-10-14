<?php

namespace App\Filament\Platform\Resources;

use App\Filament\Platform\Resources\PlanResource\Pages;
use App\Models\Plan;
use Filament\Actions;
use Filament\Forms;
use Filament\Resources\Resource;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Components\Utilities\Get;
use Filament\Schemas\Schema;
use Filament\Tables;
use Filament\Tables\Table;

class PlanResource extends Resource
{
    protected static ?string $model = Plan::class;

    protected static string|\BackedEnum|null $navigationIcon = 'heroicon-o-currency-dollar';

    protected static string|\UnitEnum|null $navigationGroup = 'Tenants';

    protected static ?int $navigationSort = 2;

    public static function form(Schema $form): Schema
    {
        return $form->schema([
            Section::make()->schema([
                Forms\Components\TextInput::make('name')
                    ->required()
                    ->maxLength(100),

                Forms\Components\TextInput::make('slug')
                    ->required()
                    ->unique(ignoreRecord: true)
                    ->alphaDash()
                    ->maxLength(50),

                Forms\Components\Textarea::make('description')
                    ->rows(2)
                    ->columnSpanFull(),

                Forms\Components\Select::make('price_unit')
                    ->options([
                        'flat'           => 'Flat monthly fee',
                        'per_subscriber' => 'Per active subscriber',
                        'revenue_share'  => 'Revenue share (%)',
                        'negotiated'     => 'Negotiated',
                    ])
                    ->required()
                    ->live(),

                Forms\Components\TextInput::make('price_monthly')
                    ->label('Monthly Price (KES)')
                    ->numeric()
                    ->prefix('KES')
                    ->visible(fn(Get $get) => $get('price_unit') === 'flat'),

                Forms\Components\TextInput::make('setup_fee')
                    ->label('One-off Setup Fee (KES)')
                    ->numeric()
                    ->prefix('KES')
                    ->default(0)
                    ->helperText('Charged once when a tenant moves onto this plan.'),

                Forms\Components\TextInput::make('max_subscribers')
                    ->numeric()
                    ->nullable()
                    ->helperText('Leave blank for unlimited'),

                Forms\Components\TextInput::make('trial_days')
                    ->numeric()
                    ->default(14),

                Forms\Components\Toggle::make('is_active')
                    ->default(true),
            ])->columns(2),
        ]);
    }

    public static function table(Table $table): Table
    {
        return $table
            ->columns([
                Tables\Columns\TextColumn::make('name')->sortable()->searchable(),
                Tables\Columns\TextColumn::make('slug')->color('gray'),
                Tables\Columns\TextColumn::make('price_unit')
                    ->formatStateUsing(fn($state) => match($state) {
                        'flat'           => 'Flat',
                        'per_subscriber' => 'Per subscriber',
                        'revenue_share'  => 'Revenue share',
                        'negotiated'     => 'Negotiated',
                        default          => $state,
                    }),
                Tables\Columns\TextColumn::make('price_monthly')
                    ->label('Price')
                    ->formatStateUsing(fn($record) => $record->getPriceLabel()),
                Tables\Columns\TextColumn::make('max_subscribers')
                    ->label('Max Subs')
                    ->formatStateUsing(fn($state) => $state ?? 'Unlimited'),
                Tables\Columns\TextColumn::make('trial_days')->suffix(' days'),
                Tables\Columns\IconColumn::make('is_active')->boolean()->label('Active'),
            ])
            ->actions([
                Actions\EditAction::make(),
                Actions\DeleteAction::make(),
            ])
            ->bulkActions([
                Actions\BulkActionGroup::make([
                    Actions\DeleteBulkAction::make(),
                ]),
            ]);
    }

    public static function getPages(): array
    {
        return [
            'index'  => Pages\ListPlans::route('/'),
            'create' => Pages\CreatePlan::route('/create'),
            'edit'   => Pages\EditPlan::route('/{record}/edit'),
        ];
    }
}
