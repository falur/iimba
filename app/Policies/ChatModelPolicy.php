<?php

declare(strict_types=1);

namespace App\Policies;

use App\Enums\Permission;
use App\Models\ChatModel;
use App\Models\User;

final class ChatModelPolicy extends ResourcePolicy
{
    /**
     * Determine whether the user can view any models.
     */
    public function viewAny(User $user): bool
    {
        return $this->isAllowed(user: $user, permission: Permission::ChatModelsViewAny);
    }

    /**
     * Determine whether the user can view the model.
     */
    public function view(User $user, ChatModel $chatModel): bool
    {
        return $this->isAllowed(user: $user, permission: Permission::ChatModelsView);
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
    public function update(User $user, ChatModel $chatModel): bool
    {
        return $this->isAllowed(user: $user, permission: Permission::ChatModelsUpdate);
    }

    /**
     * Порядок показа моделей задаётся перетаскиванием строк таблицы.
     * Право проверяется один раз на всю таблицу: записи в запросе
     * перечислены без разбора, и проверять их по одной нечем.
     */
    public function reorder(User $user): bool
    {
        return $this->isAllowed(user: $user, permission: Permission::ChatModelsUpdate);
    }

    /**
     * Модель, убранная из перечня, из каталога не исчезает: чаты на ней
     * остаются доступными для чтения, поэтому запись не удаляется.
     */
    public function delete(User $user, ChatModel $chatModel): bool
    {
        return false;
    }

    /**
     * Запуск синхронизации каталога и правка наценки по умолчанию.
     */
    public function manageCatalog(User $user): bool
    {
        return $this->isAllowed(user: $user, permission: Permission::ChatModelsUpdate);
    }
}
