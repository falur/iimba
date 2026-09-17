<?php

declare(strict_types=1);

namespace App\Filament\Resources\Users\Pages;

use App\Actions\Auth\IssuePermanentLoginCode;
use App\Actions\Auth\RevokePermanentLoginCode;
use App\Actions\Billing\AdjustBalance;
use App\Actions\Billing\CalculateRefundPlan;
use App\Actions\Billing\CancelUnsentRefund;
use App\Actions\Billing\StartRefund;
use App\Data\Billing\BalanceAdjustmentData;
use App\Enums\BalanceOperationDirection;
use App\Enums\RefundStatus;
use App\Filament\Resources\Users\UserResource;
use App\Models\PaymentRefund;
use App\Models\User;
use App\Support\Money;
use Filament\Actions\Action;
use Filament\Actions\DeleteAction;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\TextInput;
use Filament\Notifications\Notification;
use Filament\Resources\Pages\EditRecord;
use Illuminate\Contracts\Auth\Guard;
use Illuminate\Database\Eloquent\Collection;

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

            Action::make('refundBalance')
                ->label('Вернуть средства')
                ->icon('heroicon-o-arrow-uturn-left')
                ->authorize('refund')
                ->modalHeading('Возврат средств')
                ->modalDescription(fn (User $record, CalculateRefundPlan $calculateRefundPlan): string => sprintf(
                    'Баланс: %s. Доступно с учётом удержаний: %s. Вернуть можно не больше %s: '
                    .'деньги уходят на те платёжные средства, которыми была внесена оплата.',
                    Money::format($record->balance),
                    Money::format($record->availableBalance()),
                    Money::format($calculateRefundPlan->handle($record)->maximumAmount),
                ))
                ->schema([
                    TextInput::make('amount')
                        ->label('Списать с баланса, ₽')
                        ->required()
                        ->live(onBlur: true)
                        ->rule('regex:/^\d+([.,]\d{1,2})?$/')
                        ->helperText(fn (?string $state, User $record, CalculateRefundPlan $calculateRefundPlan): string => self::allocationHint(
                            enteredAmount: $state,
                            account: $record,
                            calculateRefundPlan: $calculateRefundPlan,
                        )),

                    TextInput::make('reason')
                        ->label('Причина')
                        ->required()
                        ->minLength(3)
                        ->maxLength(255)
                        ->helperText('Без причины возврат не запускается.'),
                ])
                ->action(function (array $data, User $record, StartRefund $startRefund, Guard $guard): void {
                    $enteredAmount = $data['amount'] ?? null;
                    $amount = is_string($enteredAmount) ? Money::parseRubles($enteredAmount) : null;
                    $reason = is_string($data['reason'] ?? null) ? trim($data['reason']) : '';

                    if ($amount === null || $amount <= 0 || $reason === '') {
                        Notification::make()
                            ->title('Возврат не запущен')
                            ->body('Проверьте сумму и причину: сумма указывается в рублях и должна быть больше нуля.')
                            ->danger()
                            ->send();

                        return;
                    }

                    $result = $startRefund->handle(
                        user: $record,
                        amount: $amount,
                        reason: $reason,
                        author: self::administrator($guard),
                    );

                    $this->refreshFormData(['balance']);

                    if (! $result->isStarted) {
                        Notification::make()
                            ->title('Возврат не запущен')
                            ->body(sprintf(
                                'Такую сумму вернуть нельзя: ближайшая доступная — %s.',
                                Money::format($result->reachableAmount),
                            ))
                            ->danger()
                            ->send();

                        return;
                    }

                    Notification::make()
                        ->title('Возврат запущен')
                        ->body(sprintf(
                            'Пользователю уйдёт %s, комиссия ЮKassa за приём платежа — %s. Возвратов: %d.',
                            Money::format($result->payoutAmount),
                            Money::format($result->feeAmount),
                            count($result->refundIds),
                        ))
                        ->success()
                        ->send();
                }),

            Action::make('cancelUnsentRefund')
                ->label('Отменить возврат')
                ->icon('heroicon-o-x-circle')
                ->color('warning')
                ->authorize('refund')
                ->visible(fn (User $record): bool => self::unsentRefunds($record)->isNotEmpty())
                ->modalHeading('Отмена застрявшего возврата')
                ->modalDescription(
                    'Отменить можно только возврат, запрос по которому до ЮKassa не дошёл: '
                    .'замороженные средства вернутся на баланс, а деньги пользователю не уходили. '
                    .'Возврат, который ЮKassa уже приняла, отменяется только её решением.'
                )
                ->schema([
                    Select::make('refund')
                        ->label('Возврат')
                        ->options(fn (User $record): array => self::unsentRefundOptions($record))
                        ->required()
                        ->helperText('В списке только возвраты в ожидании, не дошедшие до ЮKassa.'),
                ])
                ->action(function (array $data, User $record, CancelUnsentRefund $cancelUnsentRefund): void {
                    $chosenRefund = $data['refund'] ?? null;
                    $chosenRefundId = is_numeric($chosenRefund) ? (int) $chosenRefund : null;
                    $refund = self::unsentRefunds($record)
                        ->first(fn (PaymentRefund $unsent): bool => $unsent->id === $chosenRefundId);

                    if (! $refund instanceof PaymentRefund || ! $cancelUnsentRefund->handle($refund->id)) {
                        Notification::make()
                            ->title('Возврат не отменён')
                            ->body('Этот возврат уже ушёл в ЮKassa или закрыт: откройте карточку заново.')
                            ->danger()
                            ->send();

                        return;
                    }

                    Notification::make()
                        ->title('Возврат отменён')
                        ->body('Замороженные средства вернулись в доступный остаток. Баланс не изменился: '
                            .'деньги по этому возврату пользователю не уходили.')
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
     * Расчёт под полем суммы: сколько уйдёт пользователю, сколько удержит
     * ЮKassa комиссией и по скольким платежам пойдёт возврат. Сумму, которую
     * раскладка целиком не покрывает, запуск не примет, поэтому подсказка
     * называет ближайшую достижимую — потолок здесь не поможет, если
     * администратор уже просил меньше.
     */
    private static function allocationHint(
        ?string $enteredAmount,
        User $account,
        CalculateRefundPlan $calculateRefundPlan,
    ): string {
        $amount = $enteredAmount === null ? null : Money::parseRubles($enteredAmount);

        if ($amount === null || $amount <= 0) {
            return 'Например, 250 или 250,50. Из возвращаемой суммы удерживается комиссия ЮKassa '
                .'за приём платежа.';
        }

        $plan = $calculateRefundPlan->handle(user: $account, amount: $amount);

        if (! $plan->covers($amount)) {
            return sprintf(
                'Такую сумму вернуть нельзя: ближайшая доступная — %s.',
                Money::format($plan->reachableAmount($amount)),
            );
        }

        return sprintf(
            'Пользователю уйдёт %s, комиссия ЮKassa — %s. Платежей в возврате: %d.',
            Money::format($plan->payoutAmount),
            Money::format($plan->feeAmount),
            count($plan->allocations),
        );
    }

    /**
     * Возвраты аккаунта, застрявшие без пути к разрешению: запрос до ЮKassa
     * не дошёл, идентификатора возврата у неё нет, поэтому судьбу такого
     * возврата не принесут ни уведомление, ни досверка, а удержание под него
     * срока не имеет. Снять его может только администратор.
     *
     * @return Collection<int, PaymentRefund>
     */
    private static function unsentRefunds(User $account): Collection
    {
        return $account->paymentRefunds()
            ->where(column: 'payment_refunds.status', operator: '=', value: RefundStatus::Pending)
            ->whereNull('payment_refunds.provider_refund_id')
            ->orderByDesc('payment_refunds.created_at')
            ->get();
    }

    /**
     * Застрявшие возвраты списком выбора: дата запуска и сумма списания
     * с баланса — по ним администратор узнаёт возврат в списке карточки.
     *
     * @return array<int, string>
     */
    private static function unsentRefundOptions(User $account): array
    {
        return self::unsentRefunds($account)
            ->mapWithKeys(fn (PaymentRefund $refund): array => [
                $refund->id => sprintf(
                    '%s — %s',
                    $refund->created_at?->format('d.m.Y H:i') ?? '—',
                    Money::format($refund->amount),
                ),
            ])
            ->all();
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
