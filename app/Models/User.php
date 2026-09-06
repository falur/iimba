<?php

declare(strict_types=1);

namespace App\Models;

use App\Enums\BalanceOperationStatus;
use App\Enums\BalanceOperationType;
use Carbon\CarbonImmutable;
use Database\Factories\UserFactory;
use Filament\Models\Contracts\HasName;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Hidden;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Foundation\Auth\User as Authenticatable;
use Illuminate\Notifications\Notifiable;
use Illuminate\Support\Str;
use Spatie\Permission\Traits\HasRoles;

/**
 * @property int $id
 * @property string|null $name
 * @property string $email
 * @property CarbonImmutable|null $email_verified_at
 * @property string|null $password
 * @property int $balance
 * @property CarbonImmutable|null $blocked_at
 * @property CarbonImmutable|null $consent_at
 * @property CarbonImmutable|null $last_login_at
 * @property string|null $remember_token
 * @property CarbonImmutable|null $created_at
 * @property CarbonImmutable|null $updated_at
 * @property-read Collection<int, BalanceOperation> $balanceOperations
 * @property-read Collection<int, ImageGeneration> $imageGenerations
 */
#[Fillable(['name', 'email', 'password'])]
#[Hidden(['password', 'remember_token'])]
class User extends Authenticatable implements HasName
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
            'balance' => 'integer',
        ];
    }

    /**
     * Журнал денежных операций аккаунта.
     *
     * @return HasMany<BalanceOperation, $this>
     */
    public function balanceOperations(): HasMany
    {
        return $this->hasMany(BalanceOperation::class);
    }

    /**
     * Генерации изображений аккаунта.
     *
     * @return HasMany<ImageGeneration, $this>
     */
    public function imageGenerations(): HasMany
    {
        return $this->hasMany(ImageGeneration::class);
    }

    /**
     * Сумма действующих удержаний: эти средства заняты начатыми операциями.
     */
    public function activeHoldsAmount(): int
    {
        return (int) $this->balanceOperations()
            ->where(column: 'type', operator: '=', value: BalanceOperationType::Hold)
            ->where(column: 'status', operator: '=', value: BalanceOperationStatus::Active)
            ->sum('amount');
    }

    /**
     * Доступный баланс: фактический баланс за вычетом действующих удержаний.
     * Именно он показывается пользователю и проверяется перед новой операцией.
     */
    public function availableBalance(): int
    {
        return $this->balance - $this->activeHoldsAmount();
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
        $initials = Str::initials(value: $this->name ?? '', capitalize: true);

        return Str::length($initials) > 1
            ? Str::substr(string: $initials, start: 0, length: 1).Str::substr(string: $initials, start: -1)
            : $initials;
    }
}
