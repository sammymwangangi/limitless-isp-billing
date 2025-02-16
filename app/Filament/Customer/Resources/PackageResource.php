<?php

namespace App\Filament\Customer\Resources;

use App\Filament\Customer\Resources\PackageResource\Pages;
use App\Models\Package;
use App\Models\Subscription;
use Filament\Forms;
use Filament\Forms\Form;
use Filament\Resources\Resource;
use Filament\Tables;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\Auth;

class PackageResource extends Resource
{
    protected static ?string $model = Package::class;
    protected static ?string $navigationIcon = 'heroicon-o-cube';
    protected static ?string $navigationGroup = 'Services';
    protected static ?int $navigationSort = 1;

    public static function getEloquentQuery(): Builder
    {
        return parent::getEloquentQuery()->where('is_active', true);
    }

    public static function canCreate(): bool
    {
        return false;
    }

    public static function form(Form $form): Form
    {
        return $form
            ->schema([
                Forms\Components\Section::make('Package Details')
                    ->schema([
                        Forms\Components\TextInput::make('name')
                            ->required()
                            ->disabled(),
                        Forms\Components\TextInput::make('description')
                            ->disabled(),
                        Forms\Components\TextInput::make('speed_mbps')
                            ->label('Speed (Mbps)')
                            ->disabled(),
                        Forms\Components\TextInput::make('data_cap_mb')
                            ->label('Data Cap (MB)')
                            ->disabled()
                            ->helperText(fn ($record) => $record->data_cap_mb ? null : 'Unlimited'),
                        Forms\Components\TextInput::make('price')
                            ->required()
                            ->disabled()
                            ->prefix('$'),
                        Forms\Components\TextInput::make('billing_cycle')
                            ->disabled(),
                    ])
            ]);
    }

    public static function table(Table $table): Table
    {
        return $table
            ->columns([
                Tables\Columns\TextColumn::make('name')
                    ->searchable()
                    ->sortable(),
                Tables\Columns\TextColumn::make('description'),
                Tables\Columns\TextColumn::make('speed_mbps')
                    ->label('Speed')
                    ->formatStateUsing(fn ($state) => $state . ' Mbps')
                    ->sortable(),
                Tables\Columns\TextColumn::make('data_cap_mb')
                    ->label('Data Cap')
                    ->formatStateUsing(fn ($state) => $state ? number_format($state / 1024, 1) . ' GB' : 'Unlimited'),
                Tables\Columns\TextColumn::make('price')
                    ->money('USD')
                    ->sortable(),
                Tables\Columns\TextColumn::make('billing_cycle')
                    ->formatStateUsing(fn ($state) => ucfirst($state))
                    ->sortable(),
            ])
            ->filters([])
            ->actions([
                Tables\Actions\Action::make('subscribe')
                    ->label('Subscribe')
                    ->icon('heroicon-o-shopping-cart')
                    ->button()
                    ->color('primary')
                    ->action(function (Package $record) {
                        $customerId = Auth::user()->customer_id;
                        
                        // Check if user already has an active subscription
                        $hasActiveSubscription = Subscription::where('customer_id', $customerId)
                            ->where('status', 'active')
                            ->exists();
                            
                        if ($hasActiveSubscription) {
                            throw new \Exception('You already have an active subscription.');
                        }
                        
                        // Create new subscription
                        $startDate = now();
                        $endDate = $startDate->copy()->addMonth();
                        
                        Subscription::create([
                            'customer_id' => $customerId,
                            'package_id' => $record->id,
                            'status' => 'active',
                            'start_date' => $startDate,
                            'end_date' => $endDate,
                            'price' => $record->price,
                            'next_billing_date' => $endDate,
                        ]);
                    })
                    ->visible(fn ($record) => Auth::user()->customer_id && !Subscription::where('customer_id', Auth::user()->customer_id)
                        ->where('status', 'active')
                        ->exists()),
                Tables\Actions\ViewAction::make(),
            ])
            ->bulkActions([]);
    }

    public static function getPages(): array
    {
        return [
            'index' => Pages\ListPackages::route('/'),
            'view' => Pages\ViewPackage::route('/{record}'),
        ];
    }
}
