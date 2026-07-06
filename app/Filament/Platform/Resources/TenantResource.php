<?php

namespace App\Filament\Platform\Resources;

use App\Filament\Platform\Resources\TenantResource\Pages;
use App\Models\Tenant;
use Filament\Actions;
use Filament\Forms;
use Filament\Forms\Form;
use Filament\Notifications\Notification;
use Filament\Resources\Resource;
use Filament\Schemas\Components\Fieldset;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Components\Utilities\Get;
use Filament\Schemas\Schema;
use Filament\Tables;
use Filament\Tables\Table;
use Filament\Support\Enums\FontWeight;

class TenantResource extends Resource
{
    protected static ?string $model = Tenant::class;

    protected static string|\BackedEnum|null $navigationIcon = 'heroicon-o-building-office-2';

    protected static string|\UnitEnum|null $navigationGroup = 'Tenants';

    protected static ?string $navigationLabel = 'ISPs';

    protected static ?int $navigationSort = 1;

    public static function form(Schema $form): Schema
    {
        return $form->schema([
            Section::make('ISP Details')
                ->schema([
                    Forms\Components\TextInput::make('name')
                        ->required()
                        ->maxLength(255),

                    Forms\Components\TextInput::make('slug')
                        ->required()
                        ->unique(ignoreRecord: true)
                        ->alphaDash()
                        ->helperText('Used as the subdomain: slug.limitless.co.ke')
                        ->maxLength(63),

                    Forms\Components\TextInput::make('email')
                        ->email()
                        ->maxLength(255),

                    Forms\Components\TextInput::make('phone')
                        ->tel()
                        ->maxLength(20),
                ])->columns(2),

            Section::make('Plan & Status')
                ->schema([
                    Forms\Components\Select::make('plan')
                        ->options([
                            'trial'   => 'Trial',
                            'starter' => 'Starter (KES 2,000/mo)',
                            'growth'  => 'Growth ($0.25/subscriber)',
                            'scale'   => 'Scale (Negotiated)',
                        ])
                        ->required()
                        ->default('trial'),

                    Forms\Components\DateTimePicker::make('trial_ends_at')
                        ->label('Trial Ends At')
                        ->nullable()
                        ->visible(fn(Get $get) => $get('plan') === 'trial'),

                    Forms\Components\Toggle::make('is_active')
                        ->label('Active')
                        ->default(true),
                ])->columns(2),

            Section::make('Credentials (stored in tenant data)')
                ->description('These override the platform defaults for this ISP.')
                ->schema([
                    Fieldset::make('MobileSync SMS')
                        ->schema([
                            Forms\Components\TextInput::make('data.mobilesync.api_key')
                                ->label('API Key')
                                ->password()
                                ->revealable(),
                            Forms\Components\TextInput::make('data.mobilesync.sender_id')
                                ->label('Sender ID'),
                            Forms\Components\TextInput::make('data.mobilesync.client_id')
                                ->label('Client ID'),
                        ])->columns(3),

                    Fieldset::make('M-Pesa / Daraja')
                        ->schema([
                            Forms\Components\TextInput::make('data.daraja.consumer_key')
                                ->label('Consumer Key')
                                ->password()
                                ->revealable(),
                            Forms\Components\TextInput::make('data.daraja.consumer_secret')
                                ->label('Consumer Secret')
                                ->password()
                                ->revealable(),
                            Forms\Components\TextInput::make('data.daraja.shortcode')
                                ->label('Shortcode / Paybill'),
                            Forms\Components\TextInput::make('data.daraja.passkey')
                                ->label('Passkey')
                                ->password()
                                ->revealable(),
                        ])->columns(2),
                ])
                ->collapsible()
                ->collapsed(),
        ]);
    }

    public static function table(Table $table): Table
    {
        return $table
            ->columns([
                Tables\Columns\TextColumn::make('name')
                    ->weight(FontWeight::Bold)
                    ->searchable()
                    ->sortable(),

                Tables\Columns\TextColumn::make('slug')
                    ->label('Subdomain')
                    ->prefix(fn() => '')
                    ->formatStateUsing(fn($state) => "{$state}.limitless.co.ke")
                    ->color('gray')
                    ->copyable(),

                Tables\Columns\BadgeColumn::make('plan')
                    ->colors([
                        'gray'    => 'trial',
                        'primary' => 'starter',
                        'success' => 'growth',
                        'warning' => 'scale',
                    ]),

                Tables\Columns\TextColumn::make('trial_ends_at')
                    ->label('Trial Ends')
                    ->dateTime('d M Y')
                    ->sortable()
                    ->color(fn($record) => $record?->trial_ends_at?->isPast() ? 'danger' : 'gray')
                    ->placeholder('—'),

                Tables\Columns\IconColumn::make('is_active')
                    ->label('Active')
                    ->boolean()
                    ->sortable(),

                Tables\Columns\TextColumn::make('email')
                    ->searchable()
                    ->toggleable(isToggledHiddenByDefault: true),

                Tables\Columns\TextColumn::make('created_at')
                    ->label('Joined')
                    ->date('d M Y')
                    ->sortable()
                    ->toggleable(isToggledHiddenByDefault: true),
            ])
            ->defaultSort('created_at', 'desc')
            ->filters([
                Tables\Filters\SelectFilter::make('plan')
                    ->options([
                        'trial'   => 'Trial',
                        'starter' => 'Starter',
                        'growth'  => 'Growth',
                        'scale'   => 'Scale',
                    ]),

                Tables\Filters\TernaryFilter::make('is_active')
                    ->label('Active'),

                Tables\Filters\Filter::make('trial_expiring')
                    ->label('Trial expiring (3 days)')
                    ->query(fn($query) => $query
                        ->where('plan', 'trial')
                        ->whereBetween('trial_ends_at', [now(), now()->addDays(3)])
                    ),
            ])
            ->actions([
                Tables\Columns\Layout\Stack::make([]),
                Actions\EditAction::make(),
                Actions\Action::make('suspend')
                    ->label('Suspend')
                    ->icon('heroicon-o-x-circle')
                    ->color('danger')
                    ->requiresConfirmation()
                    ->visible(fn(Tenant $record) => $record->is_active)
                    ->action(function (Tenant $record) {
                        $record->update(['is_active' => false]);
                        Notification::make()->title('Tenant suspended')->warning()->send();
                    }),
                Actions\Action::make('activate')
                    ->label('Activate')
                    ->icon('heroicon-o-check-circle')
                    ->color('success')
                    ->visible(fn(Tenant $record) => ! $record->is_active)
                    ->action(function (Tenant $record) {
                        $record->update(['is_active' => true]);
                        Notification::make()->title('Tenant activated')->success()->send();
                    }),
                Actions\Action::make('extend_trial')
                    ->label('Extend Trial +14d')
                    ->icon('heroicon-o-clock')
                    ->color('warning')
                    ->visible(fn(Tenant $record) => $record->plan === 'trial')
                    ->action(function (Tenant $record) {
                        $base = $record->trial_ends_at?->isFuture()
                            ? $record->trial_ends_at
                            : now();
                        $record->update(['trial_ends_at' => $base->addDays(14)]);
                        Notification::make()->title('Trial extended by 14 days')->success()->send();
                    }),
            ])
            ->bulkActions([
                Actions\BulkActionGroup::make([
                    Actions\DeleteBulkAction::make(),
                    Actions\BulkAction::make('suspend_all')
                        ->label('Suspend selected')
                        ->icon('heroicon-o-x-circle')
                        ->color('danger')
                        ->requiresConfirmation()
                        ->action(fn($records) => $records->each->update(['is_active' => false])),
                ]),
            ]);
    }

    public static function getPages(): array
    {
        return [
            'index'  => Pages\ListTenants::route('/'),
            'create' => Pages\CreateTenant::route('/create'),
            'edit'   => Pages\EditTenant::route('/{record}/edit'),
        ];
    }
}
