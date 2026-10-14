<?php

namespace App\Filament\Platform\Resources;

use App\Filament\Platform\Resources\TenantInvoiceResource\Pages;
use App\Models\TenantInvoice;
use App\Services\Billing\TenantBillingService;
use Filament\Actions;
use Filament\Forms;
use Filament\Notifications\Notification;
use Filament\Resources\Resource;
use Filament\Tables;
use Filament\Tables\Table;

/**
 * Platform-admin view of what ISPs owe the platform. Manual reconciliation lives
 * here: the "Mark Paid" action is the settlement entry point (hybrid design — an
 * automated M-Pesa callback will later call the same service method).
 */
class TenantInvoiceResource extends Resource
{
    protected static ?string $model = TenantInvoice::class;

    protected static string|\BackedEnum|null $navigationIcon = 'heroicon-o-document-currency-dollar';

    protected static string|\UnitEnum|null $navigationGroup = 'Tenants';

    protected static ?int $navigationSort = 3;

    protected static ?string $navigationLabel = 'Tenant Billing';

    protected static ?string $modelLabel = 'tenant invoice';

    public static function canCreate(): bool
    {
        return false; // invoices are raised by the billing run
    }

    public static function getNavigationBadge(): ?string
    {
        $count = static::getModel()::whereIn('status', ['pending', 'overdue'])->count();

        return $count > 0 ? (string) $count : null;
    }

    public static function getNavigationBadgeColor(): ?string
    {
        return 'warning';
    }

    public static function table(Table $table): Table
    {
        return $table
            ->defaultSort('created_at', 'desc')
            ->columns([
                Tables\Columns\TextColumn::make('tenant_id')
                    ->label('Tenant')
                    ->searchable()
                    ->sortable(),
                Tables\Columns\TextColumn::make('type')
                    ->badge()
                    ->color(fn (string $state): string => $state === 'setup' ? 'info' : 'gray'),
                Tables\Columns\TextColumn::make('description')
                    ->limit(40)
                    ->toggleable(),
                Tables\Columns\TextColumn::make('amount')
                    ->money(config('platform_billing.currency', 'KES'))
                    ->sortable(),
                Tables\Columns\TextColumn::make('due_date')
                    ->date()
                    ->sortable(),
                Tables\Columns\TextColumn::make('status')
                    ->badge()
                    ->color(fn (string $state): string => match ($state) {
                        'paid'    => 'success',
                        'overdue' => 'danger',
                        'pending' => 'warning',
                        default   => 'gray',
                    }),
                Tables\Columns\TextColumn::make('paid_at')
                    ->dateTime()
                    ->placeholder('—')
                    ->toggleable(),
            ])
            ->filters([
                Tables\Filters\SelectFilter::make('status')
                    ->options([
                        'pending' => 'Pending',
                        'overdue' => 'Overdue',
                        'paid'    => 'Paid',
                        'void'    => 'Void',
                    ]),
                Tables\Filters\SelectFilter::make('type')
                    ->options(['setup' => 'Setup', 'subscription' => 'Subscription']),
            ])
            ->actions([
                Actions\Action::make('markPaid')
                    ->label('Mark Paid')
                    ->icon('heroicon-o-check-circle')
                    ->color('success')
                    ->visible(fn (TenantInvoice $record): bool => $record->status !== 'paid')
                    ->schema([
                        Forms\Components\TextInput::make('payment_reference')
                            ->label('Payment reference (optional)'),
                    ])
                    ->action(function (TenantInvoice $record, array $data) {
                        app(TenantBillingService::class)->markInvoicePaid(
                            $record,
                            'manual',
                            $data['payment_reference'] ?? null,
                        );

                        Notification::make()
                            ->title('Invoice marked paid')
                            ->body("{$record->tenant_id} — {$record->description}")
                            ->success()
                            ->send();
                    }),
            ])
            ->bulkActions([]);
    }

    public static function getPages(): array
    {
        return [
            'index' => Pages\ListTenantInvoices::route('/'),
        ];
    }
}
