<?php

namespace App\Filament\Customer\Resources;

use App\Filament\Customer\Resources\PackageResource\Pages;
use App\Models\Package;
use App\Models\Subscription;
use App\Models\Customer;
use Filament\Forms;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Schema;
use Filament\Resources\Resource;
use Filament\Tables;
use Filament\Tables\Table;
use Filament\Actions\Action;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\Auth;
use Filament\Notifications\Notification;

class PackageResource extends Resource
{
    protected static ?string $model = Package::class;
    protected static string|\BackedEnum|null $navigationIcon = 'heroicon-o-cube';
    protected static string|\UnitEnum|null $navigationGroup = 'Services';
    protected static ?int $navigationSort = 1;

    public static function getEloquentQuery(): Builder
    {
        return parent::getEloquentQuery()->where('is_active', true);
    }

    public static function canCreate(): bool
    {
        return false;
    }

    public static function form(Schema $form): Schema
    {
        return $form
            ->schema([
                Section::make('Package Details')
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
        $customer = auth()->user()->customer;
        $activePackageIds = $customer ? $customer->subscriptions()
            ->where('status', 'active')
            ->pluck('package_id')
            ->toArray() : [];

        return $table
            ->columns([
                Tables\Columns\TextColumn::make('name')
                    ->searchable()
                    ->sortable(),
                Tables\Columns\TextColumn::make('description')
                    ->searchable()
                    ->limit(50),
                Tables\Columns\TextColumn::make('download_speed')
                    ->label('Download Speed (Mbps)')
                    ->sortable(),
                Tables\Columns\TextColumn::make('upload_speed')
                    ->label('Upload Speed (Mbps)')
                    ->sortable(),
                Tables\Columns\TextColumn::make('data_cap')
                    ->label('Data Cap')
                    ->formatStateUsing(fn ($state) => $state ? number_format($state / 1024, 1) . ' GB' : 'Unlimited')
                    ->sortable(),
                Tables\Columns\TextColumn::make('price')
                    ->money('KES')
                    ->sortable(),
                Tables\Columns\TextColumn::make('validity_days')
                    ->label('Validity')
                    ->formatStateUsing(fn ($state) => $state . ' days')
                    ->sortable(),
                Tables\Columns\TextColumn::make('id')
                    ->label('Status')
                    ->formatStateUsing(function ($record) use ($activePackageIds) {
                        return in_array($record->id, $activePackageIds) ? 'Current' : 'Available';
                    })
                    ->badge()
                    ->color(fn ($state) => $state === 'Current' ? 'success' : 'gray'),
            ])
            ->filters([
                //
            ])
            ->actions([
                Action::make('subscribe')
                    ->icon('heroicon-o-shopping-cart')
                    ->button()
                    ->color('primary')
                    ->requiresConfirmation()
                    ->hidden(function (Package $record) use ($activePackageIds) {
                        return in_array($record->id, $activePackageIds);
                    })
                    ->action(function (Package $record) {
                        // Get customer record for the authenticated user
                        $customer = Customer::where('email', Auth::user()->email)->first();
                        
                        if (!$customer) {
                            Notification::make()
                                ->title('Customer Profile Not Found')
                                ->body('Could not find your customer profile. Please contact support.')
                                ->danger()
                                ->send();
                            return;
                        }

                        // Check if user already has an active subscription
                        $hasActiveSubscription = Subscription::where('customer_id', $customer->id)
                            ->where('status', 'active')
                            ->exists();

                        if ($hasActiveSubscription) {
                            Notification::make()
                                ->title('Active Subscription Exists')
                                ->body('You already have an active subscription. Please wait for it to expire or cancel it before subscribing to a new package.')
                                ->danger()
                                ->send();
                            return;
                        }

                        // Create subscription
                        $startDate = now();
                        $endDate = $startDate->addDays($record->validity_days);
                        
                        Subscription::create([
                            'customer_id' => $customer->id,
                            'package_id' => $record->id,
                            'start_date' => $startDate,
                            'end_date' => $endDate,
                            'status' => 'pending_payment',
                            'price' => $record->price,
                            'data_used_mb' => 0,
                            'next_billing_date' => $endDate,
                        ]);

                        Notification::make()
                            ->title('Package Subscribed')
                            ->body('Please proceed to make payment to activate your subscription.')
                            ->success()
                            ->send();
                    })
            ])
            ->bulkActions([])
            ->defaultSort('price', 'asc');
    }

    public static function getPages(): array
    {
        return [
            'index' => Pages\ListPackages::route('/'),
            'view' => Pages\ViewPackage::route('/{record}'),
        ];
    }
}
