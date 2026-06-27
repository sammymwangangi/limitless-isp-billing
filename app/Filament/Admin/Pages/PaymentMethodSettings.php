<?php

namespace App\Filament\Admin\Pages;

use App\Services\PaymentService;
use Filament\Actions\Action;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\TextInput;
use Filament\Notifications\Notification;
use Filament\Pages\Page;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Schema;

/**
 * Tenant-scoped M-Pesa Daraja credentials. Secrets are stored encrypted and are
 * never rendered back; blank secret fields keep the existing stored value.
 */
class PaymentMethodSettings extends Page
{
    protected static string|\BackedEnum|null $navigationIcon = 'heroicon-o-banknotes';

    protected static string|\UnitEnum|null $navigationGroup = 'Settings';

    protected static ?string $navigationLabel = 'Payment Method';

    protected static ?string $title = 'Payment Method (M-Pesa Daraja)';

    protected static ?string $slug = 'settings/payment-method';

    protected static ?int $navigationSort = 2;

    protected string $view = 'filament.admin.pages.payment-method-settings';

    /** @var array<string, mixed> */
    public ?array $data = [];

    public function mount(): void
    {
        $creds = tenant()->getDarajaCredentials();

        // Only non-secret values are prefilled. Secrets are intentionally omitted.
        $this->form->fill([
            'shortcode' => $creds['shortcode'] ?? null,
            'env'       => $creds['env'] ?? 'sandbox',
        ]);
    }

    public function form(Schema $schema): Schema
    {
        return $schema
            ->components([
                Section::make('M-Pesa Daraja')
                    ->description('Your own Safaricom Daraja Paybill. Secrets are encrypted at rest and never shown again — leave a secret blank to keep the current value.')
                    ->columns(2)
                    ->schema([
                        TextInput::make('shortcode')
                            ->label('Business Shortcode / Paybill')
                            ->required()
                            ->maxLength(20),
                        Select::make('env')
                            ->label('Environment')
                            ->options(['sandbox' => 'Sandbox', 'production' => 'Production'])
                            ->default('sandbox')
                            ->required(),
                        TextInput::make('consumer_key')
                            ->label('Consumer Key')
                            ->password()
                            ->revealable()
                            ->placeholder($this->secretPlaceholder('consumer_key'))
                            ->dehydrated(fn ($state) => filled($state)),
                        TextInput::make('consumer_secret')
                            ->label('Consumer Secret')
                            ->password()
                            ->revealable()
                            ->placeholder($this->secretPlaceholder('consumer_secret'))
                            ->dehydrated(fn ($state) => filled($state)),
                        TextInput::make('passkey')
                            ->label('Passkey')
                            ->password()
                            ->revealable()
                            ->placeholder($this->secretPlaceholder('passkey'))
                            ->dehydrated(fn ($state) => filled($state))
                            ->columnSpanFull(),
                    ]),
            ])
            ->statePath('data');
    }

    protected function getHeaderActions(): array
    {
        return [
            Action::make('save')
                ->label('Save')
                ->action('save'),
            Action::make('test')
                ->label('Test connection')
                ->color('gray')
                ->action('testConnection'),
        ];
    }

    public function save(): void
    {
        $data = $this->form->getState();
        $existing = tenant()->getDarajaCredentials();

        // Blank secrets fall back to the stored value (dehydrated() drops them from $data).
        $credentials = array_filter([
            'shortcode'       => $data['shortcode'],
            'env'             => $data['env'],
            'consumer_key'    => $data['consumer_key'] ?? ($existing['consumer_key'] ?? null),
            'consumer_secret' => $data['consumer_secret'] ?? ($existing['consumer_secret'] ?? null),
            'passkey'         => $data['passkey'] ?? ($existing['passkey'] ?? null),
        ], fn ($value) => $value !== null && $value !== '');

        tenant()->setDarajaCredentials($credentials);

        Notification::make()->title('Payment settings saved')->success()->send();
    }

    public function testConnection(): void
    {
        $this->save();

        if (app(PaymentService::class)->verifyConnection()) {
            Notification::make()->title('Daraja connection successful')->success()->send();
        } else {
            Notification::make()
                ->title('Daraja connection failed')
                ->body('Could not obtain an access token. Check your consumer key/secret and environment.')
                ->danger()
                ->send();
        }
    }

    protected function secretPlaceholder(string $key): string
    {
        return ! empty(tenant()->getDarajaCredentials()[$key] ?? null)
            ? '•••••••• (saved — leave blank to keep)'
            : 'Not set';
    }
}
