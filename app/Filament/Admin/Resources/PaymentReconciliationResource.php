<?php

namespace App\Filament\Admin\Resources;

use App\Filament\Admin\Resources\PaymentReconciliationResource\Pages;
use App\Models\Customer;
use App\Models\MpesaC2bTransaction;
use App\Services\PaymentService;
use Filament\Actions;
use Filament\Forms;
use Filament\Notifications\Notification;
use Filament\Resources\Resource;
use Filament\Tables;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;

/**
 * Surfaces this tenant's C2B (paybill) payments from the central ledger so an ISP
 * admin can see what M-Pesa received and manually attach any payment that could
 * not be matched to a customer automatically (e.g. wrong account number typed).
 */
class PaymentReconciliationResource extends Resource
{
    protected static ?string $model = MpesaC2bTransaction::class;

    protected static string|\BackedEnum|null $navigationIcon = 'heroicon-o-scale';

    protected static string|\UnitEnum|null $navigationGroup = 'Financial Management';

    protected static ?string $navigationLabel = 'Payment Reconciliation';

    protected static ?string $modelLabel = 'M-Pesa payment';

    /** Scope the central ledger to the currently-active tenant. */
    public static function getEloquentQuery(): Builder
    {
        return parent::getEloquentQuery()->where('tenant_id', tenant()?->id);
    }

    /** Nudge admins toward unresolved payments. */
    public static function getNavigationBadge(): ?string
    {
        $count = static::getEloquentQuery()->where('matched', false)->count();

        return $count > 0 ? (string) $count : null;
    }

    public static function getNavigationBadgeColor(): ?string
    {
        return 'danger';
    }

    public static function canCreate(): bool
    {
        return false; // records originate from Safaricom callbacks
    }

    public static function table(Table $table): Table
    {
        return $table
            ->defaultSort('created_at', 'desc')
            ->columns([
                Tables\Columns\TextColumn::make('trans_id')
                    ->label('M-Pesa Ref')
                    ->searchable()
                    ->copyable(),
                Tables\Columns\TextColumn::make('msisdn')
                    ->label('Payer')
                    ->searchable(),
                Tables\Columns\TextColumn::make('bill_ref')
                    ->label('Account No.')
                    ->searchable(),
                Tables\Columns\TextColumn::make('amount')
                    ->money('KES')
                    ->sortable(),
                Tables\Columns\IconColumn::make('matched')
                    ->label('Settled')
                    ->boolean(),
                Tables\Columns\TextColumn::make('created_at')
                    ->label('Received')
                    ->dateTime()
                    ->sortable()
                    ->description(fn ($record) => $record->created_at?->diffForHumans()),
            ])
            ->filters([
                Tables\Filters\TernaryFilter::make('matched')
                    ->label('Settlement')
                    ->placeholder('All')
                    ->trueLabel('Settled')
                    ->falseLabel('Unmatched'),
            ])
            ->actions([
                Actions\Action::make('settle')
                    ->label('Settle')
                    ->icon('heroicon-o-link')
                    ->color('success')
                    ->visible(fn (MpesaC2bTransaction $record): bool => ! $record->matched)
                    ->schema([
                        Forms\Components\Select::make('customer_id')
                            ->label('Attach to customer')
                            ->options(fn () => Customer::orderBy('name')->pluck('name', 'id'))
                            ->searchable()
                            ->required(),
                    ])
                    ->action(function (MpesaC2bTransaction $record, array $data) {
                        $customer = Customer::find($data['customer_id']);

                        if (! $customer) {
                            Notification::make()->title('Customer not found')->danger()->send();

                            return;
                        }

                        $payment = app(PaymentService::class)
                            ->recordC2bForCustomer($record->raw ?? [], $customer);

                        $record->update(['matched' => true, 'payment_id' => $payment->id]);

                        Notification::make()
                            ->title('Payment settled')
                            ->body("Attached {$record->trans_id} to {$customer->name}.")
                            ->success()
                            ->send();
                    }),
            ])
            ->bulkActions([]);
    }

    public static function getPages(): array
    {
        return [
            'index' => Pages\ListPaymentReconciliations::route('/'),
        ];
    }
}
