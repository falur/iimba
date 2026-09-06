<?php

declare(strict_types=1);

namespace App\Http\Middleware;

use App\Enums\Permission;
use App\Models\User;
use Filament\FilamentManager;
use Filament\Http\Middleware\Authenticate;
use Illuminate\Contracts\Auth\Factory as AuthFactory;
use Illuminate\Http\Request;
use Psr\Log\LoggerInterface;

/**
 * Вход в панель Filament: незаблокированный аккаунт с системной ролью либо с правом
 * входа. Одного пароля недостаточно. Решение принимается здесь, а не в модели:
 * отказ нужно записать в журнал вместе с источником запроса.
 */
final class AuthenticatePanel extends Authenticate
{
    public function __construct(
        AuthFactory $auth,
        private readonly FilamentManager $filament,
        private readonly LoggerInterface $logger,
    ) {
        parent::__construct($auth);
    }

    /**
     * @param  Request  $request
     * @param  array<int, string>  $guards
     */
    protected function authenticate($request, array $guards): void
    {
        $guard = $this->filament->auth();

        if (! $guard->check()) {
            $this->unauthenticated(request: $request, guards: $guards);
        }

        $this->auth->shouldUse($this->filament->getAuthGuard());

        abort_if(boolean: ! $this->isAllowed(account: $guard->user(), request: $request), code: 403);
    }

    /**
     * Отказ во входе фиксируется с причиной. Адрес почты в журнал не попадает.
     */
    private function isAllowed(mixed $account, Request $request): bool
    {
        if (! $account instanceof User) {
            return false;
        }

        if ($account->isBlocked()) {
            $this->logDenial(account: $account, request: $request, reason: 'blocked');

            return false;
        }

        $isAllowed = $account->isAdministrator()
            || $account->checkPermissionTo(permission: Permission::AdminAccess->value, guardName: Permission::GUARD);

        if (! $isAllowed) {
            $this->logDenial(account: $account, request: $request, reason: 'missing_admin_access');
        }

        return $isAllowed;
    }

    private function logDenial(User $account, Request $request, string $reason): void
    {
        $this->logger->warning(message: 'Отказ во входе в административную часть.', context: [
            'user_id' => $account->getKey(),
            'request_source' => $request->ip(),
            'limit' => $reason,
        ]);
    }
}
