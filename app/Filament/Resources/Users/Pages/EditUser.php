<?php

declare(strict_types=1);

namespace App\Filament\Resources\Users\Pages;

use App\Actions\Auth\IssuePermanentLoginCode;
use App\Actions\Auth\RevokePermanentLoginCode;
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

            Action::make('issuePermanentLoginCode')
                ->label(fn (User $record): string => $record->canLoginWithPermanentCode()
                    ? 'Перевыпустить постоянный код'
                    : 'Выдать постоянный код')
                ->icon('heroicon-o-key')
                ->authorize('update')
                ->requiresConfirmation()
                ->modalHeading('Постоянный код входа')
                ->modalDescription(fn (User $record): string => $record->canLoginWithPermanentCode()
                    ? 'Система выдаст новый код, а прежний перестанет действовать сразу.'
                    : 'Система выдаст код, которым аккаунт войдёт обычной формой входа без письма.')
                ->action(function (User $record, IssuePermanentLoginCode $issuePermanentLoginCode, Guard $guard): void {
                    $issuePermanentLoginCode->handle(account: $record, administrator: self::administrator($guard));

                    $this->refreshFormData(['permanent_login_code']);

                    Notification::make()
                        ->title('Постоянный код выдан')
                        ->body('Код виден в поле «Постоянный код входа»: раскройте его и передайте проверяющему.')
                        ->success()
                        ->send();
                }),

            Action::make('revokePermanentLoginCode')
                ->label('Отозвать постоянный код')
                ->icon('heroicon-o-no-symbol')
                ->color('warning')
                ->authorize('update')
                ->visible(fn (User $record): bool => $record->canLoginWithPermanentCode())
                ->requiresConfirmation()
                ->modalHeading('Отозвать постоянный код')
                ->modalDescription('Вход этим кодом закроется, а аккаунт вернётся к обычному входу по письму.')
                ->action(function (User $record, RevokePermanentLoginCode $revokePermanentLoginCode, Guard $guard): void {
                    $revokePermanentLoginCode->handle(account: $record, administrator: self::administrator($guard));

                    $this->refreshFormData(['permanent_login_code']);

                    Notification::make()
                        ->title('Постоянный код отозван')
                        ->body('Аккаунт входит кодом из письма, как обычный пользователь.')
                        ->success()
                        ->send();
                }),

            DeleteAction::make()
                ->modalDescription('Аккаунт и его данные удаляются безвозвратно.'),
        ];
    }

    /**
     * Администратор, от имени которого выполняется действие.
     */
    private static function administrator(Guard $guard): User
    {
        $administrator = $guard->user();

        if (! $administrator instanceof User) {
            abort(403);
        }

        return $administrator;
    }
}
