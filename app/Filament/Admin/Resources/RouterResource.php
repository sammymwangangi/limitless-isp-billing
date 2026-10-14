<?php

namespace App\Filament\Admin\Resources;

use App\Filament\Admin\Resources\RouterResource\Pages;
use App\Models\Router;
use Filament\Forms;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Schema;
use Filament\Resources\Resource;
use Filament\Actions;
use Filament\Tables;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\SoftDeletingScope;

class RouterResource extends Resource
{
    protected static ?string $model = Router::class;

    protected static string|\BackedEnum|null $navigationIcon = 'heroicon-o-server';
    protected static string|\UnitEnum|null $navigationGroup = 'Network Management';

    public static function form(Schema $form): Schema
    {
        return $form->schema([
            Section::make('Register your MikroTik')
                ->description('Give your router a name. We will help connect it securely and test it before it is ready for customers.')
                ->schema([
                    Forms\Components\TextInput::make('name')->label('Router name')->required()->maxLength(255),
                    Forms\Components\Select::make('type')->label('Services')->required()->options([
                        'pppoe' => 'Home internet (PPPoE)', 'hotspot' => 'Wi-Fi hotspot', 'both' => 'Hotspot and home internet',
                    ])->default('both'),
                    Forms\Components\TextInput::make('location')->maxLength(255),
                    Forms\Components\Textarea::make('description')->label('Notes')->maxLength(2000),
                ])->columns(2),
            Section::make('Connection setup')
                ->description('After saving, use the registration reference in the router list when arranging setup. The connection test will confirm when your MikroTik is reachable. Your existing internet connection can remain in use.')
                ->schema([]),
        ]);
    }

    public static function table(Table $table): Table
    {
        return $table
            ->columns([
                Tables\Columns\TextColumn::make('name')
                    ->searchable(),
                Tables\Columns\TextColumn::make('onboarding_id')->label('Registration reference')->copyable()->toggleable(isToggledHiddenByDefault: true),
                Tables\Columns\TextColumn::make('last_radius_seen_at')->label('Last customer connection')->since()->placeholder('Awaiting a customer connection'),
                Tables\Columns\TextColumn::make('ip_address')
                    ->searchable(),
                Tables\Columns\TextColumn::make('type')
                    ->badge()
                    ->color(fn (string $state): string => match ($state) {
                        'pppoe' => 'success',
                        'hotspot' => 'info',
                        default => 'primary',
                    }),
                Tables\Columns\TextColumn::make('status')
                    ->formatStateUsing(fn (string $state): string => match ($state) { 'pending' => 'Awaiting setup', 'active' => 'Connection verified', default => ucfirst($state) })
                    ->badge()
                    ->color(fn (string $state): string => match ($state) {
                        'active' => 'success',
                        'maintenance' => 'warning',
                        'offline' => 'danger',
                        default => 'gray',
                    }),
                Tables\Columns\TextColumn::make('location')
                    ->searchable(),
                Tables\Columns\TextColumn::make('created_at')
                    ->dateTime()
                    ->sortable()
                    ->toggleable(isToggledHiddenByDefault: true),
                Tables\Columns\TextColumn::make('updated_at')
                    ->dateTime()
                    ->sortable()
                    ->toggleable(isToggledHiddenByDefault: true),
            ])
            ->filters([
                Tables\Filters\SelectFilter::make('type')
                    ->options([
                        'pppoe' => 'PPPoE',
                        'hotspot' => 'Hotspot',
                    ]),
                Tables\Filters\SelectFilter::make('status')
                    ->options([
                        'active' => 'Active',
                        'maintenance' => 'Maintenance',
                        'offline' => 'Offline',
                        'pending' => 'Awaiting setup',
                    ]),
            ])
            ->actions([
                Actions\Action::make('testConnection')->label('Test connection')->icon('heroicon-o-signal')
                    ->action(function (Router $record) {
                        $ok = app(\App\Services\RouterApi::class)->verify($record);
                        $record->update(['status' => $ok ? 'active' : ($record->connection_verified_at ? 'offline' : 'pending'), 'last_checked_at' => now()]);
                        $notification = \Filament\Notifications\Notification::make()
                            ->title($ok ? 'Router connection verified' : 'Router connection is not ready')
                            ->body($ok ? 'Your MikroTik responded securely. Next, test a customer connection.' : 'Finish connection setup using your registration reference, then try again.');
                        if ($ok) { $notification->success(); } else { $notification->warning(); }
                        $notification->send();
                    }),
                Actions\ViewAction::make(),
                Actions\EditAction::make(),
            ])
            ->bulkActions([
                Actions\BulkActionGroup::make([
                    // Router removal needs coordinated RADIUS revocation.
                ]),
            ]);
    }

    public static function getRelations(): array
    {
        return [
            //
        ];
    }

    public static function getPages(): array
    {
        return [
            'index' => Pages\ListRouters::route('/'),
            'create' => Pages\CreateRouter::route('/create'),
            'view' => Pages\ViewRouter::route('/{record}'),
            'edit' => Pages\EditRouter::route('/{record}/edit'),
        ];
    }
}
