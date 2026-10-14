<?php

namespace App\Filament\Admin\Widgets;

use App\Services\Dashboard\DashboardMetrics;
use Filament\Tables;
use Filament\Tables\Table;
use Filament\Widgets\TableWidget as BaseWidget;

class OverdueInvoicesWidget extends BaseWidget
{
    protected static ?string $heading = 'Unpaid / overdue invoices';

    protected static ?int $sort = 2;

    protected int|string|array $columnSpan = 'full';

    public function table(Table $table): Table
    {
        return $table
            ->query(app(DashboardMetrics::class)->overdueInvoices()->with('customer')->latest('due_date'))
            ->emptyStateHeading('No overdue invoices')
            ->columns([
                Tables\Columns\TextColumn::make('invoice_number')->label('Invoice')->searchable(),
                Tables\Columns\TextColumn::make('customer.name')->label('Customer')->searchable(),
                Tables\Columns\TextColumn::make('total_amount')->label('Amount')->money('KES')->sortable(),
                Tables\Columns\TextColumn::make('due_date')->label('Due')->date()->sortable()->color('danger'),
                Tables\Columns\TextColumn::make('status')->badge()->color('warning'),
            ])
            ->paginated([5, 10]);
    }
}
