<?php

namespace App\Filament\Admin\Resources\IpPoolResource\Pages;

use App\Filament\Admin\Resources\IpPoolResource;
use Filament\Actions;
use Filament\Resources\Pages\EditRecord;

class EditIpPool extends EditRecord
{
    protected static string $resource = IpPoolResource::class;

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
