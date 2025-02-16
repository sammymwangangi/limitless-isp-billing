<?php

namespace App\Filament\Admin\Resources\IpAddressResource\Pages;

use App\Filament\Admin\Resources\IpAddressResource;
use Filament\Actions;
use Filament\Resources\Pages\EditRecord;

class EditIpAddress extends EditRecord
{
    protected static string $resource = IpAddressResource::class;

    protected function getHeaderActions(): array
    {
        return [
            Actions\ViewAction::make(),
            Actions\DeleteAction::make(),
        ];
    }

    protected function getRedirectUrl(): string
    {
        return $this->getResource()::getUrl('index');
    }
}
