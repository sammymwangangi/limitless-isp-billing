<?php

namespace App\Filament\Admin\Resources;

use App\Filament\Admin\Resources\SMSResource\Pages;
use App\Filament\Admin\Resources\SMSResource\RelationManagers;
use App\Models\SMS;
use Filament\Forms;
use Filament\Schemas\Components\Utilities\Get;
use Filament\Schemas\Schema;
use Filament\Resources\Resource;
use Filament\Actions;
use Filament\Tables;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\Eloquent\SoftDeletingScope;
use App\Services\SmsService;

class SMSResource extends Resource
{
    protected static ?string $model = SMS::class;

    protected static string|\BackedEnum|null $navigationIcon = 'heroicon-o-chat-bubble-left-right';
    
    protected static string|\UnitEnum|null $navigationGroup = 'Communications';
    
    protected static ?string $navigationLabel = 'SMS Messages';
    
    protected static ?int $navigationSort = 1;

    public static function form(Schema $form): Schema
    {
        return $form
            ->schema([
                Forms\Components\Select::make('type')
                    ->required()
                    ->options([
                        'payment_reminder' => 'Payment Reminder',
                        'disconnection_notice' => 'Disconnection Notice',
                        'payment_confirmation' => 'Payment Confirmation',
                        'bulk' => 'Bulk Message',
                        'custom' => 'Custom Message',
                    ])
                    ->default('custom')
                    ->live(),

                Forms\Components\Select::make('customer_id')
                    ->relationship('customer', 'name')
                    ->searchable()
                    ->preload()
                    ->createOptionForm([
                        Forms\Components\TextInput::make('name')
                            ->required(),
                        Forms\Components\TextInput::make('phone')
                            ->required()
                            ->tel(),
                    ])
                    ->hidden(fn (Get $get) => $get('type') === 'bulk'),

                Forms\Components\Select::make('customers')
                    ->multiple()
                    ->relationship('customer', 'name')
                    ->searchable()
                    ->preload()
                    ->hidden(fn (Get $get) => $get('type') !== 'bulk'),

                Forms\Components\Textarea::make('message')
                    ->required()
                    ->rows(3)
                    ->columnSpanFull(),

                Forms\Components\TextInput::make('recipient')
                    ->tel()
                    ->required()
                    ->hidden(fn (Get $get) => $get('type') === 'bulk'),
            ]);
    }

    public static function table(Table $table): Table
    {
        return $table
            ->columns([
                Tables\Columns\TextColumn::make('type')
                    ->badge()
                    ->colors([
                        'warning' => 'payment_reminder',
                        'danger' => 'disconnection_notice',
                        'success' => 'payment_confirmation',
                        'info' => 'bulk',
                        'primary' => 'custom',
                    ])
                    ->searchable(),
                    
                Tables\Columns\TextColumn::make('customer.name')
                    ->searchable()
                    ->sortable(),
                    
                Tables\Columns\TextColumn::make('recipient')
                    ->searchable(),
                    
                Tables\Columns\TextColumn::make('message')
                    ->limit(50)
                    ->searchable(),
                    
                Tables\Columns\TextColumn::make('status')
                    ->badge()
                    ->colors([
                        'success' => 'sent',
                        'danger' => 'failed',
                        'warning' => 'pending',
                    ])
                    ->searchable(),
                    
                Tables\Columns\TextColumn::make('delivery_status')
                    ->badge()
                    ->searchable(),
                    
                Tables\Columns\TextColumn::make('sent_at')
                    ->dateTime()
                    ->sortable(),
            ])
            ->filters([
                Tables\Filters\SelectFilter::make('type')
                    ->options([
                        'payment_reminder' => 'Payment Reminder',
                        'disconnection_notice' => 'Disconnection Notice',
                        'payment_confirmation' => 'Payment Confirmation',
                        'bulk' => 'Bulk Message',
                        'custom' => 'Custom Message',
                    ]),
                Tables\Filters\SelectFilter::make('status')
                    ->options([
                        'sent' => 'Sent',
                        'failed' => 'Failed',
                        'pending' => 'Pending',
                    ]),
                Tables\Filters\Filter::make('sent_at')
                    ->form([
                        Forms\Components\DatePicker::make('sent_from'),
                        Forms\Components\DatePicker::make('sent_until'),
                    ])
                    ->query(function (Builder $query, array $data): Builder {
                        return $query
                            ->when(
                                $data['sent_from'],
                                fn (Builder $query, $date): Builder => $query->whereDate('sent_at', '>=', $date),
                            )
                            ->when(
                                $data['sent_until'],
                                fn (Builder $query, $date): Builder => $query->whereDate('sent_at', '<=', $date),
                            );
                    })
            ])
            ->actions([
                Actions\Action::make('resend')
                    ->icon('heroicon-o-arrow-path')
                    ->color('warning')
                    ->requiresConfirmation()
                    ->visible(fn (SMS $record): bool => $record->status === 'failed')
                    ->action(function (SMS $record): void {
                        $smsService = new SmsService();
                        $smsService->sendSMS($record);
                    }),
                Actions\ViewAction::make(),
            ])
            ->bulkActions([
                Actions\BulkActionGroup::make([
                    Actions\DeleteBulkAction::make(),
                    Actions\BulkAction::make('resendFailed')
                        ->icon('heroicon-o-arrow-path')
                        ->color('warning')
                        ->requiresConfirmation()
                        ->action(function (Collection $records): void {
                            $smsService = new SmsService();
                            $records->each(function (SMS $record) use ($smsService) {
                                if ($record->status === 'failed') {
                                    $smsService->sendSMS($record);
                                }
                            });
                        })
                        ->deselectRecordsAfterCompletion(),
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
            'index' => Pages\ListSMS::route('/'),
            'create' => Pages\CreateSMS::route('/create'),
            'edit' => Pages\EditSMS::route('/{record}/edit'),
            'bulk' => Pages\SendBulkSMS::route('/bulk'),
        ];
    }
}
