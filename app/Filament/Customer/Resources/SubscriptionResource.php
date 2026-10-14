<?php

namespace App\Filament\Customer\Resources;

use App\Filament\Customer\Resources\SubscriptionResource\Pages;
use App\Models\Subscription;
use App\Models\Customer;
use App\Models\Payment;
use Filament\Forms;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Schema;
use Filament\Resources\Resource;
use Filament\Actions;
use Filament\Tables;
use Filament\Notifications\Actions\Action;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use App\Services\PaymentService;
use Filament\Notifications\Notification;

class SubscriptionResource extends Resource
{
    protected static ?string $model = Subscription::class;
    protected static string|\BackedEnum|null $navigationIcon = 'heroicon-o-wifi';
    protected static string|\UnitEnum|null $navigationGroup = 'Services';
    protected static ?int $navigationSort = 1;

    public static function getEloquentQuery(): Builder
    {
        // Get the customer record for the current user
        $customer = Customer::where('email', auth()->user()->email)->first();

        return parent::getEloquentQuery()
            ->with(['package']) // Eager load package relationship
            ->where('customer_id', $customer?->id);
    }

    public static function canCreate(): bool
    {
        return false;
    }

    public static function canDelete(Model $record): bool
    {
        return false;
    }

    public static function form(Schema $form): Schema
    {
        return $form
            ->schema([
                Section::make('Subscription Details')
                    ->schema([
                        Forms\Components\TextInput::make('package.name')
                            ->label('Package')
                            ->disabled(),
                        Forms\Components\TextInput::make('status')
                            ->disabled(),
                        Forms\Components\DatePicker::make('start_date')
                            ->disabled(),
                        Forms\Components\DatePicker::make('end_date')
                            ->disabled(),
                        Forms\Components\TextInput::make('price')
                            ->label('Monthly Price')
                            ->prefix('KES')
                            ->disabled(),
                    ])
            ]);
    }

    public static function table(Table $table): Table
    {
        return $table
            ->columns([
                Tables\Columns\TextColumn::make('package.name')
                    ->label('Package')
                    ->searchable(),
                Tables\Columns\TextColumn::make('status')
                    ->badge()
                    ->color(fn (string $state): string => match ($state) {
                        'active' => 'success',
                        'suspended' => 'danger',
                        'expired' => 'warning',
                        default => 'gray',
                    }),
                Tables\Columns\TextColumn::make('start_date')
                    ->date()
                    ->sortable(),
                Tables\Columns\TextColumn::make('end_date')
                    ->date()
                    ->sortable(),
                Tables\Columns\TextColumn::make('price')
                    ->label('Monthly Price')
                    ->money('KES')
                    ->sortable(),
            ])
            ->filters([
                Tables\Filters\SelectFilter::make('status')
                    ->options([
                        'active' => 'Active',
                        'suspended' => 'Suspended',
                        'expired' => 'Expired',
                    ]),
            ])
            ->actions([
                Actions\ViewAction::make(),
                Actions\Action::make('check_payment')
                    ->icon('heroicon-o-arrow-path')
                    ->button()
                    ->color('warning')
                    ->label('Check Payment')
                    ->visible(fn (Subscription $record): bool => $record->status === 'pending_payment')
                    ->action(function (Subscription $record, PaymentService $paymentService) {
                        $payment = Payment::where('subscription_id', $record->id)
                            ->latest()
                            ->first();

                        if (!$payment) {
                            Notification::make()
                                ->title('Payment Not Found')
                                ->body('No payment record found for this subscription.')
                                ->warning()
                                ->send();
                            return;
                        }

                        $result = $paymentService->checkPaymentStatus($payment);

                        if ($result['success']) {
                            if ($result['status'] === 'completed') {
                                Notification::make()
                                    ->title('Payment Completed')
                                    ->body('Your subscription has been activated!')
                                    ->success()
                                    ->send();
                            } else {
                                Notification::make()
                                    ->title('Payment Pending')
                                    ->body('Your payment is still being processed. Please try again in a moment.')
                                    ->warning()
                                    ->send();
                            }
                        } else {
                            Notification::make()
                                ->title('Check Failed')
                                ->body($result['message'] ?? 'Could not check payment status. Please try again.')
                                ->danger()
                                ->send();
                        }
                    }),
                Actions\Action::make('pay')
                    ->icon('heroicon-o-credit-card')
                    ->button()
                    ->color('success')
                    ->label('Pay with M-Pesa')
                    ->visible(fn (Subscription $record): bool => $record->status === 'pending_payment')
                    ->action(function (Subscription $record, PaymentService $paymentService) {
                        try {
                            $result = $paymentService->initiateMpesaPayment($record);
                            
                            if ($result['success']) {
                                $payment = Payment::where('subscription_id', $record->id)
                                    ->latest()
                                    ->first();

                                Notification::make()
                                    ->title('Payment Initiated')
                                    ->body('Please check your phone for the M-Pesa prompt and enter your PIN to complete payment.')
                                    ->success()
                                    ->persistent()
                                    ->actions([
                                        Action::make('check')
                                            ->label('Check Status')
                                            ->button()
                                            ->color('warning')
                                            ->action(function () use ($payment, $paymentService) {
                                                if (!$payment) {
                                                    Notification::make()
                                                        ->title('Payment Not Found')
                                                        ->warning()
                                                        ->send();
                                                    return;
                                                }

                                                $result = $paymentService->checkPaymentStatus($payment);
                                                
                                                if ($result['success'] && $result['status'] === 'completed') {
                                                    Notification::make()
                                                        ->title('Payment Successful')
                                                        ->body('Your subscription has been activated!')
                                                        ->success()
                                                        ->send();
                                                    $this->refresh();
                                                } else {
                                                    Notification::make()
                                                        ->title('Payment Pending')
                                                        ->body('Still waiting for your payment confirmation. Please try again.')
                                                        ->warning()
                                                        ->send();
                                                }
                                            })
                                    ])
                                    ->send();
                            } else {
                                Notification::make()
                                    ->title('Payment Failed')
                                    ->body($result['message'] ?? 'Could not initiate payment. Please try again.')
                                    ->danger()
                                    ->send();
                            }
                        } catch (\Exception $e) {
                            Notification::make()
                                ->title('Payment Failed')
                                ->body('Could not initiate payment: ' . $e->getMessage())
                                ->danger()
                                ->send();
                        }
                    }),
            ])
            ->bulkActions([]);
    }

    public static function getPages(): array
    {
        return [
            'index' => Pages\ListSubscriptions::route('/'),
            'view' => Pages\ViewSubscription::route('/{record}'),
        ];
    }
}
