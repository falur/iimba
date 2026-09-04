<?php

declare(strict_types=1);

namespace App\Models;

use App\Enums\Permission;
use Carbon\CarbonImmutable;
use Database\Factories\UserFactory;
use Filament\Models\Contracts\FilamentUser;
use Filament\Models\Contracts\HasName;
use Filament\Panel;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Hidden;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Foundation\Auth\User as Authenticatable;
use Illuminate\Notifications\Notifiable;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Str;
use Spatie\Permission\Traits\HasRoles;

/**
 * @property int $id
 * @property string|null $name
 * @property string $email
 * @property CarbonImmutable|null $email_verified_at
 * @property string|null $password
 * @property CarbonImmutable|null $blocked_at
 * @property CarbonImmutable|null $consent_at
 * @property CarbonImmutable|null $last_login_at
 * @property string|null $remember_token
 * @property CarbonImmutable|null $created_at
 * @property CarbonImmutable|null $updated_at
 */
#[Fillable(['name', 'email', 'password'])]
#[Hidden(['password', 'remember_token'])]
class User extends Authenticatable implements FilamentUser, HasName
{
    /** @use HasFactory<UserFactory> */
    use HasFactory, HasRoles, Notifiable;

    /**
     * Get the attributes that should be cast.
     *
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'email_verified_at' => 'datetime',
            'blocked_at' => 'datetime',
            'consent_at' => 'datetime',
            'last_login_at' => 'datetime',
            'password' => 'hashed',
        ];
    }

    /**
     * Заблокирован ли аккаунт. Заблокированному не отправляется код входа,
     * его сессия прекращается на следующем запросе, вход в панель закрыт.
     */
    public function isBlocked(): bool
    {
        return $this->blocked_at !== null;
    }

    /**
     * Заполнен ли профиль: указано имя и получено согласие на оба документа.
     * До этого разделы сервиса недоступны.
     */
    public function hasCompletedProfile(): bool
    {
        return $this->name !== null
            && $this->name !== ''
            && $this->consent_at !== null;
    }

    /**
     * Обладает ли аккаунт системной ролью администратора. Такая роль даёт полный
     * доступ ко всем разделам и действиям независимо от набора её прав.
     */
    public function isAdministrator(): bool
    {
        return $this->hasRole(Role::ADMINISTRATOR_ID);
    }

    /**
     * Вход в панель Filament: незаблокированный аккаунт с системной ролью
     * либо с правом входа. Одного пароля недостаточно.
     */
    public function canAccessPanel(Panel $panel): bool
    {
        if ($this->isBlocked()) {
            $this->logPanelDenial('blocked');

            return false;
        }

        $isAllowed = $this->isAdministrator()
            || $this->checkPermissionTo(Permission::AdminAccess->value, Permission::GUARD);

        if (! $isAllowed) {
            $this->logPanelDenial('missing_admin_access');
        }

        return $isAllowed;
    }

    /**
     * Отказ во входе в панель. Адрес почты в лог не попадает.
     */
    private function logPanelDenial(string $reason): void
    {
        Log::warning('Отказ во входе в административную часть.', [
            'user_id' => $this->getKey(),
            'request_source' => request()->ip(),
            'limit' => $reason,
        ]);
    }

    /**
     * Имя для административной части. Аккаунт может ещё не пройти шаг профиля —
     * в том числе первый администратор, созданный при развёртывании, — поэтому
     * вместо пустого имени показывается адрес почты.
     */
    public function getFilamentName(): string
    {
        return $this->name ?? $this->email;
    }

    /**
     * Get the user's initials
     */
    public function initials(): string
    {
        $initials = Str::initials($this->name ?? '', true);

        return Str::length($initials) > 1
            ? Str::substr($initials, 0, 1).Str::substr($initials, -1)
            : $initials;
    }
}
