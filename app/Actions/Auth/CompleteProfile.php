<?php

declare(strict_types=1);

namespace App\Actions\Auth;

use App\Data\Auth\ProfileData;
use App\Models\User;
use Illuminate\Support\Facades\Log;
use Lorisleiva\Actions\Concerns\AsAction;

/**
 * Заполнение профиля: имя и единый момент согласия на оба документа.
 * До этого разделы сервиса недоступны.
 */
final class CompleteProfile
{
    use AsAction;

    public function handle(User $account, ProfileData $data): User
    {
        $account->name = trim($data->name);
        $account->consent_at = now();
        $account->save();

        Log::info('Профиль заполнен, согласия получены.', [
            'user_id' => $account->getKey(),
        ]);

        return $account;
    }
}
