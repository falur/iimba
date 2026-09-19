<?php

declare(strict_types=1);

namespace App\Policies;

use App\Enums\Permission;
use App\Models\User;
use App\Models\VideoModel;

final class VideoModelPolicy extends ResourcePolicy
{
    /**
     * Determine whether the user can view any models.
     */
    public function viewAny(User $user): bool
    {
        return $this->isAllowed(user: $user, permission: Permission::VideoModelsViewAny);
    }

    /**
     * Determine whether the user can view the model.
     */
    public function view(User $user, VideoModel $videoModel): bool
    {
        return $this->isAllowed(user: $user, permission: Permission::VideoModelsView);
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
    public function update(User $user, VideoModel $videoModel): bool
    {
        return $this->isAllowed(user: $user, permission: Permission::VideoModelsUpdate);
    }

    /**
     * Порядок показа моделей задаётся перетаскиванием строк таблицы.
     * Право проверяется один раз на всю таблицу: записи в запросе
     * перечислены без разбора, и проверять их по одной нечем.
     */
    public function reorder(User $user): bool
    {
        return $this->isAllowed(user: $user, permission: Permission::VideoModelsUpdate);
    }

    /**
     * Модель, убранная из перечня, из каталога не исчезает: генерации на ней
     * остаются доступными для чтения, поэтому запись не удаляется.
     */
    public function delete(User $user, VideoModel $videoModel): bool
    {
        return false;
    }

    /**
     * Запуск синхронизации каталога.
     */
    public function manageCatalog(User $user): bool
    {
        return $this->isAllowed(user: $user, permission: Permission::VideoModelsUpdate);
    }
}
