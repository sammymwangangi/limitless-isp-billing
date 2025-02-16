<?php

namespace App\Filament\Admin\Resources\IpPoolResource\Pages;

use App\Filament\Admin\Resources\IpPoolResource;
use Filament\Actions;
use Filament\Resources\Pages\CreateRecord;

class CreateIpPool extends CreateRecord
{
    protected static string $resource = IpPoolResource::class;

    protected function getRedirectUrl(): string
    {
        return $this->getResource()::getUrl('index');
    }
}
