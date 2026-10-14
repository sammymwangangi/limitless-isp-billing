<?php

namespace App\Filament\Admin\Resources\MacBindingResource\Pages;

use App\Filament\Admin\Resources\MacBindingResource;
use App\Models\Customer;
use App\Models\Package;
use App\Services\MacBindingService;
use Filament\Actions;
use Filament\Forms;
use Filament\Notifications\Notification;
use Filament\Resources\Pages\ListRecords;

class ListMacBindings extends ListRecords
{
    protected static string $resource = MacBindingResource::class;

    protected function getHeaderActions(): array
    {
        return [
            Actions\Action::make('bind')
                ->label('Bind MAC')
                ->icon('heroicon-o-plus-circle')
                ->schema([
                    Forms\Components\TextInput::make('mac_address')
                        ->label('MAC address')
                        ->placeholder('AA:BB:CC:DD:EE:FF')
                        ->required(),
                    Forms\Components\Select::make('customer_id')
                        ->label('Customer (optional)')
                        ->options(fn () => Customer::orderBy('name')->pluck('name', 'id'))
                        ->searchable(),
                    Forms\Components\Select::make('package_id')
                        ->label('Package (bandwidth)')
                        ->options(fn () => Package::orderBy('name')->pluck('name', 'id'))
                        ->searchable(),
                    Forms\Components\TextInput::make('description')
                        ->label('Label (optional)'),
                ])
                ->action(function (array $data) {
                    app(MacBindingService::class)->bind(
                        $data['mac_address'],
                        $data['customer_id'] ? Customer::find($data['customer_id']) : null,
                        $data['package_id'] ? Package::find($data['package_id']) : null,
                        $data['description'] ?? null,
                    );

                    Notification::make()->title('MAC bound')->success()->send();
                }),
        ];
    }
}
