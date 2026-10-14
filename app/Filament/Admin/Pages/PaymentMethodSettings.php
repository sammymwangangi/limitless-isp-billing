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
            'env' => $creds['env'] ?? 'sandbox',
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
                            ->maxLength(20)
                            ->helperText(fn (): string => $this->lastSavedText()),
                        Select::make('env')
                            ->label('Environment')
                            ->options(['sandbox' => 'Sandbox', 'production' => 'Production'])
                            ->default('sandbox')
                            ->required(),
                        TextInput::make('consumer_key')
                            ->label('Consumer Key')
                            ->password()
                            ->placeholder($this->secretPlaceholder('consumer_key'))
                            ->helperText($this->secretHelperText('consumer_key')),
                        TextInput::make('consumer_secret')
                            ->label('Consumer Secret')
                            ->password()
                            ->placeholder($this->secretPlaceholder('consumer_secret'))
                            ->helperText($this->secretHelperText('consumer_secret')),
                        TextInput::make('passkey')
                            ->label('Passkey')
                            ->password()
                            ->placeholder($this->secretPlaceholder('passkey'))
                            ->helperText($this->secretHelperText('passkey'))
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
        $tenant = tenant();
        $existing = $tenant->getDarajaCredentials();

        // Secret fields are always dehydrated. Merge blanks on the server so a
        // browser-entered replacement cannot disappear due to client-side rules.
        $credentials = array_filter([
            'shortcode' => trim((string) $data['shortcode']),
            'env' => $data['env'],
            'consumer_key' => $this->replacementOrExisting($data, $existing, 'consumer_key'),
            'consumer_secret' => $this->replacementOrExisting($data, $existing, 'consumer_secret'),
            'passkey' => $this->replacementOrExisting($data, $existing, 'passkey'),
            'configured_at' => now()->toIso8601String(),
        ], fn ($value) => $value !== null && $value !== '');

        $tenant->setDarajaCredentials($credentials);
        $persisted = $tenant->fresh()->getDarajaCredentials();

        if ($persisted !== $credentials) {
            throw new \RuntimeException('Daraja credentials could not be verified after saving.');
        }

        // Remove entered secrets from Livewire and the browser DOM after the
        // encrypted values have round-tripped from the database.
        $this->form->fill([
            'shortcode' => $persisted['shortcode'],
            'env' => $persisted['env'] ?? 'sandbox',
            'consumer_key' => null,
            'consumer_secret' => null,
            'passkey' => null,
        ]);

        Notification::make()
            ->title('Payment settings saved')
            ->body('Credentials were verified in storage. Saved secrets remain hidden.')
            ->success()
            ->send();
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

    protected function secretHelperText(string $key): string
    {
        $value = tenant()->getDarajaCredentials()[$key] ?? null;

        if (empty($value)) {
            return 'Required before M-Pesa payments can be initiated.';
        }

        $fingerprint = strtoupper(substr(hash('sha256', (string) $value), 0, 8));

        return "Configured securely (fingerprint {$fingerprint}). "
            .'The saved value is never sent back to the browser; enter a value only to replace it.';
    }

    protected function lastSavedText(): string
    {
        $configuredAt = tenant()->getDarajaCredentials()['configured_at'] ?? null;

        return $configuredAt
            ? 'Last saved '.now()->parse($configuredAt)->format('M j, Y \a\t g:i A').'.'
            : 'No verified save has been recorded yet.';
    }

    /**
     * @param  array<string, mixed>  $data
     * @param  array<string, mixed>  $existing
     */
    protected function replacementOrExisting(array $data, array $existing, string $key): ?string
    {
        $replacement = trim((string) ($data[$key] ?? ''));

        return $replacement !== ''
            ? $replacement
            : ($existing[$key] ?? null);
    }

    protected function secretPlaceholder(string $key): string
    {
        return ! empty(tenant()->getDarajaCredentials()[$key] ?? null)
            ? 'Leave blank to keep the saved value'
            : match ($key) {
                'consumer_key' => 'Enter the consumer key',
                'consumer_secret' => 'Enter the consumer secret',
                'passkey' => 'Enter the passkey',
                default => 'Enter the secret',
            };
    }
}
