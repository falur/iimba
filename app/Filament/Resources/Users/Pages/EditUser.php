<?php

declare(strict_types=1);

namespace App\Filament\Resources\Users\Pages;

use App\Actions\Billing\AdjustBalance;
use App\Data\Billing\BalanceAdjustmentData;
use App\Enums\BalanceOperationDirection;
use App\Filament\Resources\Users\UserResource;
use App\Models\User;
use App\Support\Money;
use Filament\Actions\Action;
use Filament\Actions\DeleteAction;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\TextInput;
use Filament\Notifications\Notification;
use Filament\Resources\Pages\EditRecord;
use Illuminate\Contracts\Auth\Guard;

class EditUser extends EditRecord
{
    protected static string $resource = UserResource::class;

    /**
     * @return array<int, Action|DeleteAction>
     */
    protected function getHeaderActions(): array
    {
        return [
            Action::make('adjustBalance')
                ->label('Изменить баланс')
                ->icon('heroicon-o-banknotes')
                ->authorize('update')
                ->modalHeading('Корректировка баланса')
                ->modalDescription(fn (User $record): string => sprintf(
                    'Текущий баланс: %s. Доступно с учётом удержаний: %s.',
                    Money::format($record->balance),
                    Money::format($record->availableBalance()),
                ))
                ->schema([
                    Select::make('direction')
                        ->label('Направление')
                        ->options([
                            BalanceOperationDirection::Plus->value => 'Начислить',
                            BalanceOperationDirection::Minus->value => 'Списать',
                        ])
                        ->default(BalanceOperationDirection::Plus->value)
                        ->required(),

                    TextInput::make('amount')
                        ->label('Сумма, ₽')
                        ->required()
                        ->rule('regex:/^\d+([.,]\d{1,2})?$/')
                        ->helperText('Например, 250 или 250,50.'),

                    TextInput::make('reason')
                        ->label('Причина')
                        ->required()
                        ->minLength(3)
                        ->maxLength(255)
                        ->helperText('Без причины корректировка не сохраняется.'),
                ])
                ->action(function (array $data, User $record, AdjustBalance $adjustBalance, Guard $guard): void {
                    $author = $guard->user();
                    $enteredAmount = $data['amount'] ?? null;
                    $amount = is_string($enteredAmount) ? Money::parseRubles($enteredAmount) : null;

                    if (! $author instanceof User || $amount === null || $amount <= 0) {
                        Notification::make()
                            ->title('Корректировка не сохранена')
                            ->body('Проверьте сумму: она указывается в рублях и должна быть больше нуля.')
                            ->danger()
                            ->send();

                        return;
                    }

                    $adjustBalance->handle(account: $record, author: $author, data: BalanceAdjustmentData::validateAndCreate([
                        'amount' => $amount,
                        'direction' => $data['direction'] ?? null,
                        'reason' => $data['reason'] ?? '',
                    ]));

                    $this->refreshFormData(['balance']);

                    Notification::make()
                        ->title('Баланс изменён')
                        ->body('Операция сохранена в журнале как корректировка.')
                        ->success()
                        ->send();
                }),

            DeleteAction::make()
                ->modalDescription('Аккаунт и его данные удаляются безвозвратно.'),
        ];
    }
}
