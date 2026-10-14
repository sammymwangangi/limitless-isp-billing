<?php

namespace App\Filament\Admin\Pages;

use Filament\Actions\Action;
use Filament\Forms\Components\ColorPicker;
use Filament\Forms\Components\FileUpload;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\Toggle;
use Filament\Notifications\Notification;
use Filament\Pages\Page;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Schema;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;

class CaptivePortalSettings extends Page
{
    protected static string|\BackedEnum|null $navigationIcon = 'heroicon-o-wifi';

    protected static string|\UnitEnum|null $navigationGroup = 'Settings';

    protected static ?string $navigationLabel = 'Captive Portal';

    protected static ?string $title = 'Captive Portal';

    protected static ?string $slug = 'settings/captive-portal';

    protected static ?int $navigationSort = 2;

    protected string $view = 'filament.admin.pages.captive-portal-settings';

    /** @var array<string, mixed> */
    public ?array $data = [];

    public function mount(): void
    {
        $settings = tenant()->getPortalSettings();

        $this->form->fill([
            'enabled' => $settings['enabled'],
            'theme' => $settings['theme'],
            'language' => $settings['language'],
            'support_phone' => $settings['support_phone'],
            'support_email' => $settings['support_email'],
            'primary_color' => $settings['primary_color'],
            'background_image' => $settings['background_image'],
            'post_purchase_redirect_url' => $settings['post_purchase_redirect_url'],
            'terms_enabled' => $settings['terms_enabled'],
            'terms_content' => $settings['terms_content'],
        ]);
    }

    public function form(Schema $schema): Schema
    {
        return $schema
            ->components([
                Section::make('Portal basics')
                    ->description('Control the public Wi-Fi entry page subscribers see before they connect.')
                    ->columns(2)
                    ->schema([
                        Toggle::make('enabled')
                            ->label('Enable captive portal')
                            ->default(true),
                        Select::make('theme')
                            ->label('Portal theme')
                            ->options([
                                'signal' => 'Signal',
                                'compact' => 'Compact',
                                'banner' => 'Banner',
                            ])
                            ->required()
                            ->default('signal'),
                        Select::make('language')
                            ->label('Portal language')
                            ->options([
                                'en' => 'English',
                            ])
                            ->required()
                            ->default('en'),
                        ColorPicker::make('primary_color')
                            ->label('Primary color')
                            ->required()
                            ->regex('/^#[0-9a-fA-F]{6}$/')
                            ->helperText('Used for portal buttons, highlights, and branded accents.')
                            ->default('#2563eb'),
                    ]),

                Section::make('Support and handoff')
                    ->description('Show customers how to reach you and where to go after a successful purchase.')
                    ->columns(2)
                    ->schema([
                        TextInput::make('support_phone')
                            ->label('Support phone')
                            ->tel()
                            ->maxLength(32),
                        TextInput::make('support_email')
                            ->label('Support email')
                            ->email()
                            ->maxLength(255),
                        TextInput::make('post_purchase_redirect_url')
                            ->label('Post-purchase redirect URL')
                            ->url()
                            ->placeholder('https://example.com')
                            ->columnSpanFull(),
                    ]),

                Section::make('Visuals')
                    ->schema([
                        FileUpload::make('background_image')
                            ->label('Background image')
                            ->image()
                            ->disk('public')
                            ->visibility('public')
                            ->directory(fn (): string => 'portal/'.tenant('id'))
                            ->acceptedFileTypes(['image/jpeg', 'image/png', 'image/webp'])
                            ->maxSize(5120)
                            ->helperText('JPG, PNG, or WebP up to 5 MB. The image is stored publicly for the subscriber portal.')
                            ->imageEditor(),
                    ]),

                Section::make('Terms')
                    ->description('Require subscribers to accept your access terms before redeeming a voucher.')
                    ->schema([
                        Toggle::make('terms_enabled')
                            ->label('Require acceptance'),
                        Textarea::make('terms_content')
                            ->label('Terms content')
                            ->rows(6)
                            ->maxLength(5000),
                    ]),
            ])
            ->statePath('data');
    }

    protected function getHeaderActions(): array
    {
        return [
            Action::make('save')->label('Save')->action('save'),
            Action::make('openPortal')
                ->label('View live portal')
                ->url('/portal')
                ->openUrlInNewTab()
                ->color('gray'),
        ];
    }

    public function save(): void
    {
        $data = $this->form->getState();
        $tenant = tenant();
        $previousBackgroundImage = $tenant->getPortalSettings()['background_image'] ?? null;

        $tenant->setPortalSettings([
            'enabled' => (bool) ($data['enabled'] ?? true),
            'theme' => $data['theme'] ?? 'signal',
            'language' => $data['language'] ?? 'en',
            'support_phone' => $data['support_phone'] ?? null,
            'support_email' => $data['support_email'] ?? null,
            'primary_color' => $data['primary_color'] ?? '#2563eb',
            'background_image' => $data['background_image'] ?? null,
            'post_purchase_redirect_url' => $data['post_purchase_redirect_url'] ?? null,
            'terms_enabled' => (bool) ($data['terms_enabled'] ?? false),
            'terms_content' => $data['terms_content'] ?? null,
        ]);

        $savedSettings = $tenant->fresh()->getPortalSettings();
        $savedBackgroundImage = $savedSettings['background_image'] ?? null;
        $tenantImageDirectory = 'portal/'.$tenant->getTenantKey().'/';

        if (
            is_string($previousBackgroundImage)
            && $previousBackgroundImage !== $savedBackgroundImage
            && Str::startsWith($previousBackgroundImage, $tenantImageDirectory)
        ) {
            Storage::disk('public')->delete($previousBackgroundImage);
        }

        // Refill from persisted state so upload previews and normalized values
        // immediately match what a subsequent page load will display.
        $this->form->fill($savedSettings);

        Notification::make()->title('Captive portal settings saved')->success()->send();
    }
}
