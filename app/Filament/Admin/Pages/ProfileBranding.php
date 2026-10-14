<?php

namespace App\Filament\Admin\Pages;

use App\Models\Tenant;
use Filament\Actions\Action;
use Filament\Forms\Components\ColorPicker;
use Filament\Forms\Components\FileUpload;
use Filament\Forms\Components\TextInput;
use Filament\Notifications\Notification;
use Filament\Pages\Page;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Schema;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;

/**
 * Tenant-scoped profile & branding: ISP name, logo, contact details, and a
 * theme-colour stub (wired for a later theming pass). Name/phone/email are real
 * tenant columns; logo and theme_color are virtual attributes.
 */
class ProfileBranding extends Page
{
    protected static string|\BackedEnum|null $navigationIcon = 'heroicon-o-identification';

    protected static string|\UnitEnum|null $navigationGroup = 'Settings';

    protected static ?string $navigationLabel = 'Profile & Branding';

    protected static ?string $title = 'Profile & Branding';

    protected static ?string $slug = 'settings/branding';

    protected static ?int $navigationSort = 1;

    protected string $view = 'filament.admin.pages.profile-branding';

    /** @var array<string, mixed> */
    public ?array $data = [];

    public function mount(): void
    {
        $tenant = tenant();
        $logo = $this->migrateLegacyLogo($tenant);

        $this->form->fill([
            'name' => $tenant->name,
            'email' => $tenant->email,
            'phone' => $tenant->phone,
            'logo' => $logo,
            'theme_color' => $tenant->theme_color,
        ]);
    }

    public function form(Schema $schema): Schema
    {
        return $schema
            ->components([
                Section::make('Organisation')
                    ->columns(2)
                    ->schema([
                        TextInput::make('name')
                            ->label('ISP name')
                            ->required()
                            ->maxLength(255),
                        TextInput::make('email')
                            ->label('Support email')
                            ->email(),
                        TextInput::make('phone')
                            ->label('Support phone')
                            ->tel(),
                        ColorPicker::make('theme_color')
                            ->label('Theme colour')
                            ->helperText('Reserved for upcoming panel theming.'),
                    ]),

                Section::make('Logo')
                    ->schema([
                        FileUpload::make('logo')
                            ->label('Logo')
                            ->image()
                            ->disk('public')
                            ->visibility('public')
                            ->directory(fn (): string => 'branding/'.tenant('id'))
                            ->acceptedFileTypes(['image/jpeg', 'image/png', 'image/webp'])
                            ->maxSize(2048)
                            ->helperText('JPG, PNG, or WebP up to 2 MB. Used in the admin panel and subscriber portal.')
                            ->imageEditor(),
                    ]),
            ])
            ->statePath('data');
    }

    protected function getHeaderActions(): array
    {
        return [
            Action::make('save')->label('Save')->action('save'),
        ];
    }

    public function save(): void
    {
        $data = $this->form->getState();
        $tenant = tenant();
        $previousLogo = $tenant->logo;
        $logo = $data['logo'] ?? null;

        if (is_array($logo)) {
            $logo = array_values($logo)[0] ?? null;
        }

        $tenant->update([
            'name' => trim((string) $data['name']),
            'email' => $data['email'] ?? null,
            'phone' => $data['phone'] ?? null,
            'logo' => is_string($logo) && $logo !== '' ? $logo : null,
            'theme_color' => $data['theme_color'] ?? null,
        ]);

        $persisted = $tenant->fresh();
        $tenantLogoDirectory = 'branding/'.$tenant->getTenantKey().'/';

        if (
            is_string($previousLogo)
            && $previousLogo !== $persisted->logo
            && Str::startsWith($previousLogo, $tenantLogoDirectory)
        ) {
            Storage::disk('public')->delete($previousLogo);
        }

        $this->form->fill([
            'name' => $persisted->name,
            'email' => $persisted->email,
            'phone' => $persisted->phone,
            'logo' => $persisted->logo,
            'theme_color' => $persisted->theme_color,
        ]);

        Notification::make()
            ->title('Branding saved')
            ->body('Your logo and organisation details were verified in storage.')
            ->success()
            ->send();
    }

    protected function migrateLegacyLogo(Tenant $tenant): ?string
    {
        $logo = $tenant->logo;

        if (! is_string($logo) || $logo === '') {
            return null;
        }

        if (Storage::disk('public')->exists($logo)) {
            return $logo;
        }

        if (! Storage::disk('local')->exists($logo)) {
            return $logo;
        }

        $migratedLogo = 'branding/'.$tenant->getTenantKey().'/'.basename($logo);

        Storage::disk('public')->put(
            $migratedLogo,
            Storage::disk('local')->get($logo),
            ['visibility' => 'public'],
        );

        if (! Storage::disk('public')->exists($migratedLogo)) {
            return $logo;
        }

        $tenant->update(['logo' => $migratedLogo]);
        Storage::disk('local')->delete($logo);

        return $migratedLogo;
    }
}
