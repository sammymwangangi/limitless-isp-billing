<?php

namespace App\Filament\Admin\Resources\DeviceResource\Pages;

use App\Filament\Admin\Resources\DeviceResource;
use Filament\Actions;
use Filament\Resources\Pages\ViewRecord;

class ViewDevice extends ViewRecord
{
    protected static string $resource = DeviceResource::class;

    protected function getHeaderActions(): array
    {
        return [
            Actions\EditAction::make(),
            Actions\Action::make('view_status')
                ->icon('heroicon-o-signal')
                ->url(fn () => route('filament.customer.resources.devices.status', ['record' => $this->record]))
                ->openUrlInNewTab(),
        ];
    }
}
