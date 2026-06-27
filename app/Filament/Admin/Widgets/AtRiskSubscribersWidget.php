<?php

namespace App\Filament\Admin\Widgets;

use App\Services\Dashboard\DashboardMetrics;
use Filament\Tables;
use Filament\Tables\Table;
use Filament\Widgets\TableWidget as BaseWidget;

class AtRiskSubscribersWidget extends BaseWidget
{
    protected static ?string $heading = 'At-risk subscribers (30+ days idle)';

    protected static ?int $sort = 4;

    protected int|string|array $columnSpan = 'full';

    public function table(Table $table): Table
    {
        return $table
            ->query(app(DashboardMetrics::class)->atRiskSubscribers(30)->with(['customer', 'package'])->orderBy('end_date'))
            ->emptyStateHeading('No at-risk subscribers')
            ->columns([
                Tables\Columns\TextColumn::make('customer.name')->label('Customer')->searchable(),
                Tables\Columns\TextColumn::make('package.name')->label('Plan'),
                Tables\Columns\TextColumn::make('end_date')->label('Expires')->date()->sortable(),
                Tables\Columns\TextColumn::make('status')->badge()->color('gray'),
            ])
            ->paginated([5, 10]);
    }
}
