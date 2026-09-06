<?php

declare(strict_types=1);

namespace App\Actions\Auth;

use App\Data\Auth\ProfileData;
use App\Models\User;
use Lorisleiva\Actions\Concerns\AsAction;

final class UpdateProfile
{
    use AsAction;

    public function handle(User $account, ProfileData $data): void
    {
        $account->name = trim($data->name);
        $account->save();
    }
}
