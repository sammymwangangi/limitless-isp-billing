<?php

namespace App\Filament\Admin\Resources\RouterResource\Pages;

use App\Filament\Admin\Resources\RouterResource;
use Filament\Actions;
use Filament\Resources\Pages\CreateRecord;

class CreateRouter extends CreateRecord
{
    protected static string $resource = RouterResource::class;

    protected function handleRecordCreation(array $data): \Illuminate\Database\Eloquent\Model
    {
        return app(\App\Services\RouterRegistration::class)->save($data);
    }

    protected function getRedirectUrl(): string
    {
        return $this->getResource()::getUrl('index');
    }
}
