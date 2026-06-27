<?php

namespace App\Filament\Admin\Widgets;

use App\Models\Device;
use Filament\Actions;
use Filament\Tables;
use Filament\Tables\Table;
use Filament\Widgets\TableWidget as BaseWidget;
use Illuminate\Database\Eloquent\Builder;

class DeviceMonitoringTable extends BaseWidget
{
    protected static ?int $sort = 24;

    protected static ?string $heading = 'Device Status';
    protected ?string $pollingInterval = '15s';

    public function table(Table $table): Table
    {
        return $table
            ->query(
                Device::query()
                    ->with(['customer', 'package', 'latestMonitoringLog'])
                    ->whereHas('latestMonitoringLog')
                    ->latest('last_seen')
            )
            ->columns([
                Tables\Columns\TextColumn::make('hostname')
                    ->searchable()
                    ->sortable(),
                    
                Tables\Columns\TextColumn::make('customer.name')
                    ->label('Customer')
                    ->searchable()
                    ->sortable(),
                    
                Tables\Columns\TextColumn::make('package.name')
                    ->label('Package')
                    ->sortable(),
                    
                Tables\Columns\TextColumn::make('last_seen')
                    ->dateTime()
                    ->sortable()
                    ->color(fn (Device $record): string => 
                        $record->last_seen >= now()->subMinutes(5) ? 'success' : 'danger'
                    ),
                    
                Tables\Columns\TextColumn::make('latestMonitoringLog.signal_strength')
                    ->label('Signal')
                    ->formatStateUsing(fn ($state) => $state ? "{$state} dBm" : '-')
                    ->color(fn ($state) => 
                        $state >= -70 ? 'success' : 
                        ($state >= -80 ? 'warning' : 'danger')
                    ),
                    
                Tables\Columns\TextColumn::make('latestMonitoringLog.rx_rate')
                    ->label('Download')
                    ->formatStateUsing(fn ($state) => number_format($state / 1000000, 2) . ' Mbps'),
                    
                Tables\Columns\TextColumn::make('latestMonitoringLog.tx_rate')
                    ->label('Upload')
                    ->formatStateUsing(fn ($state) => number_format($state / 1000000, 2) . ' Mbps'),
            ])
            ->defaultSort('last_seen', 'desc')
            ->filters([
                Tables\Filters\SelectFilter::make('status')
                    ->options([
                        'online' => 'Online',
                        'offline' => 'Offline',
                    ])
                    ->query(function (Builder $query, array $data): Builder {
                        return match ($data['value']) {
                            'online' => $query->where('last_seen', '>=', now()->subMinutes(5)),
                            'offline' => $query->where('last_seen', '<', now()->subMinutes(5)),
                            default => $query,
                        };
                    }),
                    
                Tables\Filters\SelectFilter::make('signal_quality')
                    ->options([
                        'good' => 'Good Signal (> -70 dBm)',
                        'fair' => 'Fair Signal (-80 to -70 dBm)',
                        'poor' => 'Poor Signal (< -80 dBm)',
                    ])
                    ->query(function (Builder $query, array $data): Builder {
                        return match ($data['value']) {
                            'good' => $query->whereHas('latestMonitoringLog', fn ($q) => 
                                $q->where('signal_strength', '>=', -70)
                            ),
                            'fair' => $query->whereHas('latestMonitoringLog', fn ($q) => 
                                $q->whereBetween('signal_strength', [-80, -70])
                            ),
                            'poor' => $query->whereHas('latestMonitoringLog', fn ($q) => 
                                $q->where('signal_strength', '<', -80)
                            ),
                            default => $query,
                        };
                    }),
            ])
            ->actions([
                Actions\Action::make('view_details')
                    ->url(fn (Device $record): string => route('filament.admin.resources.devices.view', ['record' => $record]))
                    ->icon('heroicon-m-arrow-top-right-on-square'),
            ]);
    }
}
