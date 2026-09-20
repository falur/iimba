<?php

declare(strict_types=1);

namespace App\Policies;

use App\Enums\Permission;
use App\Models\AudioVoice;
use App\Models\User;

/**
 * Доступ к справочнику голосов. Перечень приносит синхронизация, поэтому
 * администратор правит только показываемое имя, активность и порядок.
 */
final class AudioVoicePolicy extends ResourcePolicy
{
    /**
     * Determine whether the user can view any models.
     */
    public function viewAny(User $user): bool
    {
        return $this->isAllowed(user: $user, permission: Permission::AudioVoicesViewAny);
    }

    /**
     * Determine whether the user can view the model.
     */
    public function view(User $user, AudioVoice $audioVoice): bool
    {
        return $this->isAllowed(user: $user, permission: Permission::AudioVoicesView);
    }

    /**
     * Перечень голосов приносит синхронизация: вручную голос не заводится.
     */
    public function create(User $user): bool
    {
        return false;
    }

    /**
     * Determine whether the user can update the model.
     */
    public function update(User $user, AudioVoice $audioVoice): bool
    {
        return $this->isAllowed(user: $user, permission: Permission::AudioVoicesUpdate);
    }

    /**
     * Порядок показа голосов задаётся перетаскиванием строк таблицы.
     */
    public function reorder(User $user): bool
    {
        return $this->isAllowed(user: $user, permission: Permission::AudioVoicesUpdate);
    }

    /**
     * Голос, исчезнувший из перечня, из справочника не удаляется: на нём
     * остаются генерации.
     */
    public function delete(User $user, AudioVoice $audioVoice): bool
    {
        return false;
    }
}
