<?php

namespace App\Filament\Admin\Resources\IpAddressResource\Pages;

use App\Filament\Admin\Resources\IpAddressResource;
use Filament\Actions;
use Filament\Resources\Pages\ViewRecord;

class ViewIpAddress extends ViewRecord
{
    protected static string $resource = IpAddressResource::class;

    protected function getHeaderActions(): array
    {
        return [
            Actions\EditAction::make(),
        ];
    }
}
