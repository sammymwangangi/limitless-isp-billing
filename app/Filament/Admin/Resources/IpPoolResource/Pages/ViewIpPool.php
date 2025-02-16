<?php

namespace App\Filament\Admin\Resources\IpPoolResource\Pages;

use App\Filament\Admin\Resources\IpPoolResource;
use Filament\Actions;
use Filament\Resources\Pages\ViewRecord;

class ViewIpPool extends ViewRecord
{
    protected static string $resource = IpPoolResource::class;

    protected function getHeaderActions(): array
    {
        return [
            Actions\EditAction::make(),
        ];
    }
}
