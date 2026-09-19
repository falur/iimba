<?php

declare(strict_types=1);

namespace App\Policies;

use App\Enums\Permission;
use App\Models\ImageModel;
use App\Models\User;

final class ImageModelPolicy extends ResourcePolicy
{
    /**
     * Determine whether the user can view any models.
     */
    public function viewAny(User $user): bool
    {
        return $this->isAllowed(user: $user, permission: Permission::ImageModelsViewAny);
    }

    /**
     * Determine whether the user can view the model.
     */
    public function view(User $user, ImageModel $imageModel): bool
    {
        return $this->isAllowed(user: $user, permission: Permission::ImageModelsView);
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
    public function update(User $user, ImageModel $imageModel): bool
    {
        return $this->isAllowed(user: $user, permission: Permission::ImageModelsUpdate);
    }

    /**
     * Порядок показа моделей задаётся перетаскиванием строк таблицы.
     * Право проверяется один раз на всю таблицу: записи в запросе
     * перечислены без разбора, и проверять их по одной нечем.
     */
    public function reorder(User $user): bool
    {
        return $this->isAllowed(user: $user, permission: Permission::ImageModelsUpdate);
    }

    /**
     * Модель, убранная из перечня, из каталога не исчезает: генерации на ней
     * остаются доступными для чтения, поэтому запись не удаляется.
     */
    public function delete(User $user, ImageModel $imageModel): bool
    {
        return false;
    }

    /**
     * Запуск синхронизации каталога.
     */
    public function manageCatalog(User $user): bool
    {
        return $this->isAllowed(user: $user, permission: Permission::ImageModelsUpdate);
    }
}
