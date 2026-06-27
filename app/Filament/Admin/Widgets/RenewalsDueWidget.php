<?php

namespace App\Filament\Admin\Widgets;

use App\Services\Dashboard\DashboardMetrics;
use Filament\Tables;
use Filament\Tables\Table;
use Filament\Widgets\TableWidget as BaseWidget;

class RenewalsDueWidget extends BaseWidget
{
    protected static ?string $heading = 'Renewals due (next 48h)';

    protected static ?int $sort = 3;

    protected int|string|array $columnSpan = 'full';

    public function table(Table $table): Table
    {
        return $table
            ->query(app(DashboardMetrics::class)->renewalsDue(48)->with(['customer', 'package'])->orderBy('end_date'))
            ->emptyStateHeading('No renewals due in the next 48 hours')
            ->columns([
                Tables\Columns\TextColumn::make('customer.name')->label('Customer')->searchable(),
                Tables\Columns\TextColumn::make('package.name')->label('Plan'),
                Tables\Columns\TextColumn::make('price')->label('Amount')->money('KES')->sortable(),
                Tables\Columns\TextColumn::make('end_date')->label('Expires')->dateTime()->sortable()->color('warning'),
            ])
            ->paginated([5, 10]);
    }
}
