<?php

declare(strict_types=1);

namespace App\Actions\Auth;

use App\Models\LoginCode;
use App\Models\User;
use Lorisleiva\Actions\Concerns\AsAction;

/**
 * Выдача постоянного кода входа проверяющему аккаунту. Код генерирует система:
 * придуманный человеком код предсказуем, а вся стойкость постоянного кода держится
 * на случайности и пределе попыток. Перевыпуск — та же операция: прежний код
 * перестаёт действовать сразу.
 *
 * Возвращается сам код: администратор обязан увидеть его и передать проверяющему.
 */
final class IssuePermanentLoginCode
{
    use AsAction;

    public function handle(User $account, User $administrator): string
    {
        $code = $this->generateCode();

        $account->permanent_login_code = $code;
        $account->permanent_login_code_enabled = true;
        $account->save();

        LoginCode::query()->where(column: 'email', operator: '=', value: $account->email)->delete();

        return $code;
    }

    /**
     * Шестизначный код с ведущими нулями: форма входа и её проверка остаются прежними.
     */
    private function generateCode(): string
    {
        return str_pad(string: (string) random_int(min: 0, max: 999999), length: 6, pad_string: '0', pad_type: STR_PAD_LEFT);
    }
}
