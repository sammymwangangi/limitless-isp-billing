<?php

namespace App\Filament\Admin\Resources\VoucherResource\Pages;

use App\Filament\Admin\Resources\VoucherResource;
use App\Models\Package;
use App\Services\VoucherService;
use Filament\Actions;
use Filament\Forms;
use Filament\Notifications\Notification;
use Filament\Resources\Pages\ListRecords;

class ListVouchers extends ListRecords
{
    protected static string $resource = VoucherResource::class;

    protected function getHeaderActions(): array
    {
        return [
            Actions\Action::make('generate')
                ->label('Generate Batch')
                ->icon('heroicon-o-plus-circle')
                ->schema([
                    Forms\Components\Select::make('package_id')
                        ->label('Package')
                        ->options(fn () => Package::orderBy('name')->pluck('name', 'id'))
                        ->required(),
                    Forms\Components\TextInput::make('count')
                        ->label('How many')
                        ->numeric()
                        ->minValue(1)
                        ->maxValue(1000)
                        ->default(50)
                        ->required(),
                    Forms\Components\TextInput::make('validity_days')
                        ->label('Validity (days)')
                        ->numeric()
                        ->minValue(1)
                        ->default(1),
                    Forms\Components\TextInput::make('expires_days')
                        ->label('Unused expiry (days, optional)')
                        ->numeric()
                        ->minValue(1),
                ])
                ->action(function (array $data) {
                    $package = Package::find($data['package_id']);

                    if (! $package) {
                        Notification::make()->title('Package not found')->danger()->send();

                        return;
                    }

                    $batch = app(VoucherService::class)->generateBatch(
                        $package,
                        (int) $data['count'],
                        $data['validity_days'] ? (int) $data['validity_days'] : null,
                        $data['expires_days'] ? (int) $data['expires_days'] : null,
                    );

                    Notification::make()
                        ->title("Generated {$batch->count()} vouchers")
                        ->body("Batch {$batch->first()->batch}")
                        ->success()
                        ->send();
                }),
        ];
    }
}
