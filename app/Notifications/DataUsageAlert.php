<?php

namespace App\Notifications;

use Illuminate\Bus\Queueable;
use Illuminate\Notifications\Notification;
use Illuminate\Notifications\Messages\MailMessage;

class DataUsageAlert extends Notification
{
    use Queueable;

    protected $data;

    public function __construct(array $data)
    {
        $this->data = $data;
    }

    public function via($notifiable): array
    {
        return ['mail', 'database', 'custom-sms'];
    }

    public function toMail($notifiable): MailMessage
    {
        $usedGB = round($this->data['data_used'] / 1024, 2);
        $capGB = round($this->data['data_cap'] / 1024, 2);

        return (new MailMessage)
            ->subject('Data Usage Alert')
            ->line("Your data usage has reached {$this->data['threshold']}% of your monthly limit.")
            ->line("Used: {$usedGB} GB")
            ->line("Monthly Cap: {$capGB} GB")
            ->action('View Details', url('/customer/subscriptions'))
            ->line('Please manage your data usage to avoid service interruption.');
    }

    public function toArray($notifiable): array
    {
        return [
            'customer_id' => $this->data['customer']->id,
            'subscription_id' => $this->data['subscription']->id,
            'threshold' => $this->data['threshold'],
            'usage_percentage' => $this->data['usage_percentage'],
            'data_used' => $this->data['data_used'],
            'data_cap' => $this->data['data_cap'],
        ];
    }

    public function toCustomSms($notifiable)
    {
        $usedGB = round($this->data['data_used'] / 1024, 2);
        $capGB = round($this->data['data_cap'] / 1024, 2);

        return "Data Usage Alert: You have used {$this->data['threshold']}% of your monthly data allowance. Used: {$usedGB}GB of {$capGB}GB.";
    }
}
