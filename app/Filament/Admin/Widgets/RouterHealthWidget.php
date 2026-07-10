<?php

namespace App\Filament\Admin\Widgets;

use App\Models\Router;
use Filament\Tables;
use Filament\Tables\Table;
use Filament\Widgets\TableWidget as BaseWidget;

class RouterHealthWidget extends BaseWidget
{
    protected static ?string $heading = 'Router Health';

    protected static ?int $sort = 21;

    protected int|string|array $columnSpan = 'full';

    public function table(Table $table): Table
    {
        return $table
            ->query(
                Router::query()->withCount([
                    'devices',
                    'devices as online_devices_count' => fn ($q) => $q->where('status', 'active'),
                ])
            )
            ->paginated(false)
            ->columns([
                Tables\Columns\TextColumn::make('name')->weight('bold'),
                Tables\Columns\TextColumn::make('ip_address')->label('IP'),
                Tables\Columns\TextColumn::make('type')->badge(),
                Tables\Columns\TextColumn::make('status')
                    ->badge()
                    ->color(fn (string $state): string => match ($state) {
                        'active'      => 'success',
                        'maintenance' => 'warning',
                        'offline'     => 'danger',
                        default       => 'gray',
                    }),
                Tables\Columns\TextColumn::make('online_devices_count')
                    ->label('Online / Total')
                    ->formatStateUsing(fn ($state, Router $record) => "{$state} / {$record->devices_count}"),
                Tables\Columns\TextColumn::make('last_checked_at')
                    ->label('Checked')
                    ->since()
                    ->placeholder('never'),
            ]);
    }
}
