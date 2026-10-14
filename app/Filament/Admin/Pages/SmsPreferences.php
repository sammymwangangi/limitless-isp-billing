<?php

namespace App\Filament\Admin\Pages;

use App\Services\Sms\SmsProviderFactory;
use App\Services\SmsService;
use Filament\Actions\Action;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\TextInput;
use Filament\Notifications\Notification;
use Filament\Pages\Page;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Components\Utilities\Get;
use Filament\Schemas\Schema;

/**
 * Tenant-scoped SMS preferences: choose a gateway (MobileSync or Africa's
 * Talking) and enter that gateway's own credentials + Sender ID. Secrets are
 * stored encrypted and never rendered back.
 */
class SmsPreferences extends Page
{
    protected static string|\BackedEnum|null $navigationIcon = 'heroicon-o-chat-bubble-left-right';

    protected static string|\UnitEnum|null $navigationGroup = 'Settings';

    protected static ?string $navigationLabel = 'SMS Preferences';

    protected static ?string $title = 'SMS Preferences';

    protected static ?string $slug = 'settings/sms';

    protected static ?int $navigationSort = 3;

    protected string $view = 'filament.admin.pages.sms-preferences';

    /** @var array<string, mixed> */
    public ?array $data = [];

    public function mount(): void
    {
        $tenant = tenant();
        $mobi = $tenant->getMobilesyncCredentials();
        $at = $tenant->getAfricasTalkingCredentials();

        // Non-secret values are prefilled; API keys are not.
        $this->form->fill([
            'provider'        => $tenant->getSmsProvider(),
            'mobi_sender_id'  => $mobi['sender_id'] ?? null,
            'mobi_client_id'  => $mobi['client_id'] ?? null,
            'at_username'     => $at['username'] ?? null,
            'at_sender_id'    => $at['sender_id'] ?? null,
        ]);
    }

    public function form(Schema $schema): Schema
    {
        return $schema
            ->components([
                Section::make('SMS Gateway')
                    ->description('Choose your provider and enter its credentials. API keys are encrypted at rest and never shown again — leave blank to keep the current value.')
                    ->columns(2)
                    ->schema([
                        Select::make('provider')
                            ->label('Provider')
                            ->options([
                                SmsProviderFactory::MOBILESYNC      => 'MobileSync',
                                SmsProviderFactory::AFRICAS_TALKING => "Africa's Talking",
                            ])
                            ->live()
                            ->columnSpanFull(),

                        // MobileSync fields
                        TextInput::make('mobi_sender_id')
                            ->label('Sender ID')
                            ->visible(fn (Get $get) => $get('provider') === SmsProviderFactory::MOBILESYNC),
                        TextInput::make('mobi_client_id')
                            ->label('Client ID')
                            ->visible(fn (Get $get) => $get('provider') === SmsProviderFactory::MOBILESYNC),
                        TextInput::make('mobi_api_key')
                            ->label('API Key')
                            ->password()
                            ->revealable()
                            ->placeholder($this->secretPlaceholder('mobilesync', 'api_key'))
                            ->dehydrated(fn ($state) => filled($state))
                            ->visible(fn (Get $get) => $get('provider') === SmsProviderFactory::MOBILESYNC)
                            ->columnSpanFull(),

                        // Africa's Talking fields
                        TextInput::make('at_username')
                            ->label('Username')
                            ->helperText('Use "sandbox" for the AT sandbox.')
                            ->visible(fn (Get $get) => $get('provider') === SmsProviderFactory::AFRICAS_TALKING),
                        TextInput::make('at_sender_id')
                            ->label('Sender ID / Short code')
                            ->visible(fn (Get $get) => $get('provider') === SmsProviderFactory::AFRICAS_TALKING),
                        TextInput::make('at_api_key')
                            ->label('API Key')
                            ->password()
                            ->revealable()
                            ->placeholder($this->secretPlaceholder('africas_talking', 'api_key'))
                            ->dehydrated(fn ($state) => filled($state))
                            ->visible(fn (Get $get) => $get('provider') === SmsProviderFactory::AFRICAS_TALKING)
                            ->columnSpanFull(),
                    ]),
            ])
            ->statePath('data');
    }

    protected function getHeaderActions(): array
    {
        return [
            Action::make('save')->label('Save')->action('save'),
            Action::make('sendTest')
                ->label('Send test SMS')
                ->color('gray')
                ->form([
                    TextInput::make('phone')->label('Phone (2547XXXXXXXX)')->required(),
                ])
                ->action(fn (array $data) => $this->sendTest($data['phone'])),
        ];
    }

    public function save(): void
    {
        $data = $this->form->getState();
        $tenant = tenant();

        $provider = $data['provider'] ?? null;
        $tenant->setSmsProvider($provider);

        if ($provider === SmsProviderFactory::MOBILESYNC) {
            $existing = $tenant->getMobilesyncCredentials();
            $tenant->setMobilesyncCredentials(array_filter([
                'sender_id' => $data['mobi_sender_id'] ?? null,
                'client_id' => $data['mobi_client_id'] ?? null,
                'api_key'   => $data['mobi_api_key'] ?? ($existing['api_key'] ?? null),
            ], fn ($v) => $v !== null && $v !== ''));
        } elseif ($provider === SmsProviderFactory::AFRICAS_TALKING) {
            $existing = $tenant->getAfricasTalkingCredentials();
            $tenant->setAfricasTalkingCredentials(array_filter([
                'username'  => $data['at_username'] ?? null,
                'sender_id' => $data['at_sender_id'] ?? null,
                'api_key'   => $data['at_api_key'] ?? ($existing['api_key'] ?? null),
            ], fn ($v) => $v !== null && $v !== ''));
        }

        Notification::make()->title('SMS preferences saved')->success()->send();
    }

    protected function sendTest(string $phone): void
    {
        $this->save();

        try {
            $ok = app(SmsService::class)->send($phone, 'Test message from your ISP billing system.');
        } catch (\App\Exceptions\SmsNotConfiguredException $e) {
            Notification::make()->title('SMS not configured')->body($e->getMessage())->danger()->send();

            return;
        }

        $ok
            ? Notification::make()->title('Test SMS sent')->success()->send()
            : Notification::make()->title('Test SMS failed')->body('The gateway rejected the message.')->danger()->send();
    }

    protected function secretPlaceholder(string $provider, string $key): string
    {
        $creds = $provider === 'mobilesync'
            ? tenant()->getMobilesyncCredentials()
            : tenant()->getAfricasTalkingCredentials();

        return ! empty($creds[$key] ?? null)
            ? '•••••••• (saved — leave blank to keep)'
            : 'Not set';
    }
}
