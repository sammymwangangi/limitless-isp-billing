<?php

namespace App\Filament\Admin\Resources\SMSResource\Pages;

use App\Filament\Admin\Resources\SMSResource;
use App\Models\Customer;
use App\Services\SMSService;
use Filament\Actions\Action;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\Textarea;
use Filament\Resources\Pages\Page;
use Filament\Notifications\Notification;

class SendBulkSMS extends Page
{
    protected static string $resource = SMSResource::class;

    protected static string $view = 'filament.admin.resources.s-m-s-resource.pages.send-bulk-s-m-s';

    protected static ?string $title = 'Send Bulk SMS';

    protected function getHeaderActions(): array
    {
        return [
            Action::make('sendBulk')
                ->label('Send Bulk SMS')
                ->form([
                    Select::make('customers')
                        ->multiple()
                        ->label('Select Customers')
                        ->options(Customer::pluck('name', 'id'))
                        ->searchable()
                        ->preload()
                        ->required(),
                    
                    Textarea::make('message')
                        ->label('Message')
                        ->required()
                        ->rows(3)
                        ->columnSpanFull(),
                ])
                ->action(function (array $data): void {
                    $customers = Customer::whereIn('id', $data['customers'])->get();
                    $smsService = new SMSService();
                    $success = 0;
                    $failed = 0;

                    foreach ($customers as $customer) {
                        $sms = SMS::create([
                            'customer_id' => $customer->id,
                            'message' => $data['message'],
                            'recipient' => $customer->phone,
                            'type' => 'bulk',
                            'status' => 'pending',
                        ]);

                        if ($smsService->sendSMS($sms)) {
                            $success++;
                        } else {
                            $failed++;
                        }
                    }
                    
                    Notification::make()
                        ->title('Bulk SMS Results')
                        ->body("Successfully sent: {$success}\nFailed: {$failed}")
                        ->success()
                        ->send();
                }),
        ];
    }
}
