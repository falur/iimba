<?php

declare(strict_types=1);

namespace App\Filament\Resources\Users\Pages;

use App\Filament\Resources\Users\UserResource;
use App\Models\User;
use Filament\Resources\Pages\CreateRecord;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Log;

class CreateUser extends CreateRecord
{
    protected static string $resource = UserResource::class;

    protected function afterCreate(): void
    {
        $account = $this->getRecord();

        if (! $account instanceof User) {
            return;
        }

        Log::info('Аккаунт создан администратором.', [
            'user_id' => $account->getKey(),
            'administrator_id' => Auth::id(),
        ]);
    }
}
