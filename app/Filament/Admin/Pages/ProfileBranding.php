<?php

namespace App\Filament\Admin\Pages;

use Filament\Actions\Action;
use Filament\Forms\Components\ColorPicker;
use Filament\Forms\Components\FileUpload;
use Filament\Forms\Components\TextInput;
use Filament\Notifications\Notification;
use Filament\Pages\Page;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Schema;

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

        $this->form->fill([
            'name'        => $tenant->name,
            'email'       => $tenant->email,
            'phone'       => $tenant->phone,
            'logo'        => $tenant->logo,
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
                            ->directory('branding')
                            ->maxSize(2048)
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

        tenant()->update([
            'name'        => $data['name'],
            'email'       => $data['email'] ?? null,
            'phone'       => $data['phone'] ?? null,
            'logo'        => $data['logo'] ?? null,
            'theme_color' => $data['theme_color'] ?? null,
        ]);

        Notification::make()->title('Branding saved')->success()->send();
    }
}
