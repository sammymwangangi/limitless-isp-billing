<?php

namespace App\Filament\Admin\Widgets;

use App\Models\Subscription;
use Filament\Tables;
use Filament\Tables\Table;
use Filament\Widgets\TableWidget as BaseWidget;

class TopConsumersWidget extends BaseWidget
{
    protected static ?string $heading = 'Top Data Consumers';

    protected static ?int $sort = 31;

    protected int|string|array $columnSpan = 'full';

    public function table(Table $table): Table
    {
        return $table
            ->query(
                Subscription::query()
                    ->with(['customer', 'package'])
                    ->where('data_used_mb', '>', 0)
                    ->orderByDesc('data_used_mb')
                    ->limit(10)
            )
            ->paginated(false)
            ->columns([
                Tables\Columns\TextColumn::make('customer.name')
                    ->label('Customer')
                    ->weight('bold'),
                Tables\Columns\TextColumn::make('package.name')
                    ->label('Package'),
                Tables\Columns\TextColumn::make('status')
                    ->badge()
                    ->color(fn (string $state): string => match ($state) {
                        'active'    => 'success',
                        'suspended' => 'danger',
                        default     => 'gray',
                    }),
                Tables\Columns\TextColumn::make('data_used_mb')
                    ->label('Data Used')
                    ->formatStateUsing(fn (int $state): string => $state >= 1024 ? number_format($state / 1024, 1) . ' GB' : $state . ' MB')
                    ->sortable(),
            ]);
    }
}
