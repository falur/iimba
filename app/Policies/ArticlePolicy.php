<?php

declare(strict_types=1);

namespace App\Policies;

use App\Enums\Permission;
use App\Models\Article;
use App\Models\User;

final class ArticlePolicy extends ResourcePolicy
{
    /**
     * Determine whether the user can view any models.
     */
    public function viewAny(User $user): bool
    {
        return $this->isAllowed(user: $user, permission: Permission::ArticlesViewAny);
    }

    /**
     * Determine whether the user can view the model.
     */
    public function view(User $user, Article $article): bool
    {
        return $this->isAllowed(user: $user, permission: Permission::ArticlesView);
    }

    /**
     * Determine whether the user can create models.
     */
    public function create(User $user): bool
    {
        return $this->isAllowed(user: $user, permission: Permission::ArticlesCreate);
    }

    /**
     * Determine whether the user can update the model.
     */
    public function update(User $user, Article $article): bool
    {
        return $this->isAllowed(user: $user, permission: Permission::ArticlesUpdate);
    }

    /**
     * Удаление записки необратимо и уносит её картинки вместе с записью.
     */
    public function delete(User $user, Article $article): bool
    {
        return $this->isAllowed(user: $user, permission: Permission::ArticlesDelete);
    }
}
