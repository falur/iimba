<?php

declare(strict_types=1);

namespace App\Providers;

use App\Models\User;
use Illuminate\Support\Facades\Gate;
use Laravel\Horizon\HorizonApplicationServiceProvider;

class HorizonServiceProvider extends HorizonApplicationServiceProvider
{
    /**
     * Register the Horizon gate.
     *
     * Панель очередей открыта по тому же условию, что вход в панель Filament:
     * перечень адресов разошёлся бы с правами при первом же новом администраторе.
     */
    protected function gate(): void
    {
        Gate::define(ability: 'viewHorizon', callback: static function (?User $user = null): bool {
            return $user instanceof User && $user->canAccessAdministration();
        });
    }
}
