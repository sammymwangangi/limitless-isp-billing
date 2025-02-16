<?php

namespace App\Filament\Admin\Resources\RouterResource\Pages;

use App\Filament\Admin\Resources\RouterResource;
use Filament\Actions;
use Filament\Resources\Pages\ViewRecord;

class ViewRouter extends ViewRecord
{
    protected static string $resource = RouterResource::class;

    protected function getHeaderActions(): array
    {
        return [
            Actions\EditAction::make(),
        ];
    }
}
