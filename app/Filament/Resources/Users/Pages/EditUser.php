<?php

declare(strict_types=1);

namespace App\Filament\Resources\Users\Pages;

use App\Filament\Resources\Users\UserResource;
use App\Models\Role;
use App\Models\User;
use Filament\Actions\DeleteAction;
use Filament\Resources\Pages\EditRecord;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Log;

class EditUser extends EditRecord
{
    protected static string $resource = UserResource::class;

    /**
     * Роли аккаунта до сохранения — по ним определяется, что назначено и что снято.
     *
     * @var array<int, int>
     */
    private array $rolesBeforeSave = [];

    /**
     * @return array<int, DeleteAction>
     */
    protected function getHeaderActions(): array
    {
        return [
            DeleteAction::make()
                ->modalDescription('Аккаунт и его данные удаляются безвозвратно.')
                ->after(function (User $record): void {
                    Log::info('Аккаунт удалён.', [
                        'user_id' => $record->getKey(),
                        'administrator_id' => Auth::id(),
                    ]);
                }),
        ];
    }

    protected function beforeSave(): void
    {
        $this->rolesBeforeSave = $this->currentRoleIds();
    }

    protected function afterSave(): void
    {
        $account = $this->getRecord();

        if (! $account instanceof User) {
            return;
        }

        $administratorId = Auth::id();
        $rolesAfterSave = $this->currentRoleIds();

        $assigned = array_values(array_diff($rolesAfterSave, $this->rolesBeforeSave));
        $revoked = array_values(array_diff($this->rolesBeforeSave, $rolesAfterSave));

        if ($assigned !== []) {
            Log::info('Роли аккаунту назначены.', [
                'user_id' => $account->getKey(),
                'administrator_id' => $administratorId,
                'role_ids' => $assigned,
            ]);
        }

        if ($revoked !== []) {
            Log::info('Роли с аккаунта сняты.', [
                'user_id' => $account->getKey(),
                'administrator_id' => $administratorId,
                'role_ids' => $revoked,
            ]);
        }

        if (filled($this->data['password'] ?? null)) {
            Log::info('Пароль аккаунта изменён.', [
                'user_id' => $account->getKey(),
                'administrator_id' => $administratorId,
            ]);
        }
    }

    /**
     * @return array<int, int>
     */
    private function currentRoleIds(): array
    {
        $account = $this->getRecord();

        if (! $account instanceof User) {
            return [];
        }

        $ids = [];

        foreach ($account->roles()->pluck((new Role)->getQualifiedKeyName()) as $id) {
            if (is_int($id) || is_string($id)) {
                $ids[] = (int) $id;
            }
        }

        return $ids;
    }
}
