<?php

namespace App\Notifications\Channels;

use App\Services\SmsService;
use Illuminate\Notifications\Notification;

class SmsChannel
{
    protected $smsService;

    public function __construct(SmsService $smsService)
    {
        $this->smsService = $smsService;
    }

    public function send($notifiable, Notification $notification)
    {
        if (!method_exists($notification, 'toCustomSms')) {
            return;
        }

        $message = $notification->toCustomSms($notifiable);

        if (!$message || !$notifiable->phone) {
            return;
        }

        $this->smsService->send($notifiable->phone, $message);
    }
}
