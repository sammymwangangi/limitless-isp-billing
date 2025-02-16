<?php

namespace App\Filament\Admin\Resources\RouterResource\Pages;

use App\Filament\Admin\Resources\RouterResource;
use Filament\Actions;
use Filament\Resources\Pages\ListRecords;

class ListRouters extends ListRecords
{
    protected static string $resource = RouterResource::class;

    protected function getHeaderActions(): array
    {
        return [
            Actions\CreateAction::make(),
        ];
    }
}
