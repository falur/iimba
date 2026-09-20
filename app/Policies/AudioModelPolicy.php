<?php

declare(strict_types=1);

namespace App\Policies;

use App\Enums\Permission;
use App\Models\AudioModel;
use App\Models\User;

final class AudioModelPolicy extends ResourcePolicy
{
    /**
     * Determine whether the user can view any models.
     */
    public function viewAny(User $user): bool
    {
        return $this->isAllowed(user: $user, permission: Permission::AudioModelsViewAny);
    }

    /**
     * Determine whether the user can view the model.
     */
    public function view(User $user, AudioModel $audioModel): bool
    {
        return $this->isAllowed(user: $user, permission: Permission::AudioModelsView);
    }

    /**
     * Состав каталога задаётся приложением: вручную модель не заводится.
     */
    public function create(User $user): bool
    {
        return false;
    }

    /**
     * Determine whether the user can update the model.
     */
    public function update(User $user, AudioModel $audioModel): bool
    {
        return $this->isAllowed(user: $user, permission: Permission::AudioModelsUpdate);
    }

    /**
     * Порядок показа моделей задаётся перетаскиванием строк таблицы.
     * Право проверяется один раз на всю таблицу: записи в запросе
     * перечислены без разбора, и проверять их по одной нечем.
     */
    public function reorder(User $user): bool
    {
        return $this->isAllowed(user: $user, permission: Permission::AudioModelsUpdate);
    }

    /**
     * Модель, убранная из перечня, из каталога не исчезает: генерации на ней
     * остаются доступными для чтения, поэтому запись не удаляется.
     */
    public function delete(User $user, AudioModel $audioModel): bool
    {
        return false;
    }

    /**
     * Запуск синхронизации каталога и съёмки образцов голосов.
     */
    public function manageCatalog(User $user): bool
    {
        return $this->isAllowed(user: $user, permission: Permission::AudioModelsUpdate);
    }
}
