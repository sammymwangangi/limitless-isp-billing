<?php

namespace App\Filament\Admin\Resources\SMSResource\Pages;

use App\Filament\Admin\Resources\SMSResource;
use App\Models\SMS;
use App\Services\SMSService;
use Filament\Actions;
use Filament\Resources\Pages\CreateRecord;

class CreateSMS extends CreateRecord
{
    protected static string $resource = SMSResource::class;

    protected function afterCreate(): void
    {
        // Get the created SMS record
        $sms = SMS::find($this->record->id);

        // Send the SMS
        $smsService = new SMSService();
        $smsService->sendSMS($sms);
    }
}
