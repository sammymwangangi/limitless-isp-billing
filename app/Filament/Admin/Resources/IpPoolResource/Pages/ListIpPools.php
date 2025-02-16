<?php

namespace App\Filament\Admin\Resources\IpPoolResource\Pages;

use App\Filament\Admin\Resources\IpPoolResource;
use Filament\Actions;
use Filament\Resources\Pages\ListRecords;

class ListIpPools extends ListRecords
{
    protected static string $resource = IpPoolResource::class;

    protected function getHeaderActions(): array
    {
        return [
            Actions\CreateAction::make(),
        ];
    }
}
