<?php

declare(strict_types=1);

namespace App\Models;

use App\Enums\BalanceOperationStatus;
use App\Enums\BalanceOperationType;
use App\Enums\MediaGenerationStatus;
use App\Enums\Permission;
use Carbon\CarbonImmutable;
use Database\Factories\UserFactory;
use Filament\Models\Contracts\HasName;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Hidden;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasManyThrough;
use Illuminate\Database\Eloquent\Relations\HasOne;
use Illuminate\Foundation\Auth\User as Authenticatable;
use Illuminate\Notifications\Notifiable;
use Illuminate\Support\Str;
use Spatie\Image\Enums\Fit;
use Spatie\MediaLibrary\HasMedia;
use Spatie\MediaLibrary\InteractsWithMedia;
use Spatie\MediaLibrary\MediaCollections\Models\Media;
use Spatie\Permission\Traits\HasRoles;

/**
 * @property int $id
 * @property string|null $name
 * @property string $email
 * @property CarbonImmutable|null $email_verified_at
 * @property string|null $password
 * @property string|null $permanent_login_code
 * @property bool $permanent_login_code_enabled
 * @property int $balance
 * @property CarbonImmutable|null $blocked_at
 * @property CarbonImmutable|null $consent_at
 * @property CarbonImmutable|null $last_login_at
 * @property string|null $remember_token
 * @property CarbonImmutable|null $created_at
 * @property CarbonImmutable|null $updated_at
 * @property-read Collection<int, SocialAccount> $socialAccounts
 * @property-read Collection<int, BalanceOperation> $balanceOperations
 * @property-read Collection<int, Payment> $payments
 * @property-read Collection<int, PaymentRefund> $paymentRefunds
 * @property-read Collection<int, ImageGeneration> $imageGenerations
 * @property-read Collection<int, VideoGeneration> $videoGenerations
 * @property-read Collection<int, AudioGeneration> $audioGenerations
 * @property-read TelegramAccount|null $telegramAccount
 */
#[Fillable(['name', 'email', 'password'])]
#[Hidden(['password', 'remember_token', 'permanent_login_code'])]
class User extends Authenticatable implements HasMedia, HasName
{
    /** @use HasFactory<UserFactory> */
    use HasFactory, HasRoles, InteractsWithMedia, Notifiable;

    /**
     * Сколько незавершённых генераций может быть у аккаунта одновременно.
     * Предел общий для всех разделов генерации, поэтому живёт на аккаунте,
     * а не в отдельном домене.
     */
    public const int MAX_PENDING_GENERATIONS = 3;

    /** Картинки, загруженные пользователем во вкладку «Файл» редактора изображений. */
    public const string GALLERY_COLLECTION = 'gallery';

    /** Сколько картинок помещается в галерее одного аккаунта. */
    public const int MAX_GALLERY_IMAGES = 100;

    /**
     * Предельная сторона хранимой картинки галереи в пикселях. Загруженный
     * файл приводится к ней с сохранением пропорций, и в галерею ложится
     * только уменьшенная копия: холст работает с картинкой этого порядка,
     * а хранение и раздача оригиналов стоили бы денег без пользы.
     */
    public const int GALLERY_MAX_SIDE = 2600;

    /** Превью картинки галереи для сетки вкладки. */
    public const string GALLERY_PREVIEW_CONVERSION = 'preview';

    /** Сторона квадрата, в который вписывается превью картинки галереи. */
    public const int GALLERY_PREVIEW_SIDE = 480;

    /** Свойство медиа с шириной хранимой картинки в пикселях. */
    public const string GALLERY_WIDTH_PROPERTY = 'width';

    /** Свойство медиа с высотой хранимой картинки в пикселях. */
    public const string GALLERY_HEIGHT_PROPERTY = 'height';

    /** Свойство медиа с адресом страницы-источника картинки, пришедшей не с устройства. */
    public const string GALLERY_SOURCE_URL_PROPERTY = 'source_url';

    /** Свойство медиа с именем автора картинки, пришедшей не с устройства. */
    public const string GALLERY_AUTHOR_PROPERTY = 'author';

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
            'permanent_login_code' => 'encrypted',
            'permanent_login_code_enabled' => 'boolean',
            'balance' => 'integer',
        ];
    }

    /**
     * Галерея картинок редактора изображений: файлы лежат в объектном
     * хранилище, диск приложения медиа не хранит.
     */
    public function registerMediaCollections(): void
    {
        $this->addMediaCollection(self::GALLERY_COLLECTION);
    }

    /**
     * Превью картинки галереи для сетки вкладки: без него открытие вкладки
     * тянуло бы из объектного хранилища до сотни полноразмерных файлов,
     * а его исходящий трафик тарифицируется. Считается очередью от хранимой
     * картинки и объявлено только для коллекции галереи.
     */
    public function registerMediaConversions(?Media $media = null): void
    {
        $this->addMediaConversion(self::GALLERY_PREVIEW_CONVERSION)
            ->performOnCollections(self::GALLERY_COLLECTION)
            ->fit(fit: Fit::Max, desiredWidth: self::GALLERY_PREVIEW_SIDE, desiredHeight: self::GALLERY_PREVIEW_SIDE);
    }

    /**
     * Привязки профилей соцсетей к аккаунту: по ним человек входит быстрым
     * входом, не запрашивая код.
     *
     * @return HasMany<SocialAccount, $this>
     */
    public function socialAccounts(): HasMany
    {
        return $this->hasMany(SocialAccount::class);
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
     * Платежи пополнения аккаунта.
     *
     * @return HasMany<Payment, $this>
     */
    public function payments(): HasMany
    {
        return $this->hasMany(Payment::class);
    }

    /**
     * Возвраты по платежам аккаунта: и запущенные администратором,
     * и сделанные в кабинете провайдера.
     *
     * @return HasManyThrough<PaymentRefund, Payment, $this>
     */
    public function paymentRefunds(): HasManyThrough
    {
        return $this->hasManyThrough(related: PaymentRefund::class, through: Payment::class);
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
     * Генерации видео аккаунта.
     *
     * @return HasMany<VideoGeneration, $this>
     */
    public function videoGenerations(): HasMany
    {
        return $this->hasMany(VideoGeneration::class);
    }

    /**
     * Генерации аудио аккаунта.
     *
     * @return HasMany<AudioGeneration, $this>
     */
    public function audioGenerations(): HasMany
    {
        return $this->hasMany(AudioGeneration::class);
    }

    /**
      * Подключение аккаунта к телеграм-боту. Оно единственно: у аккаунта
     * не больше одного Telegram.
     *
     * @return HasOne<TelegramAccount, $this>
     */
    public function telegramAccount(): HasOne
    {
        return $this->hasOne(TelegramAccount::class);
    }

    /**
     * Получатель ли аккаунт сообщений бота: подключение есть и оно не молчит.
     * Молчащее подключение означает, что бот заблокирован получателем, —
     * писать ему нельзя, хотя вход во встроенное приложение работает.
     */
    public function isTelegramMessageRecipient(): bool
    {
        $telegramAccount = $this->telegramAccount;

        return $telegramAccount !== null && ! $telegramAccount->isMuted();
    }

    /**
     * Число незавершённых генераций аккаунта: они занимают места в общем
     * пределе одновременных генераций, и все три медиа-раздела делят его
     * вместе.
     */
    public function pendingGenerationsCount(): int
    {
        $pending = [MediaGenerationStatus::Queued, MediaGenerationStatus::Running];

        return $this->imageGenerations()->whereIn(column: 'status', values: $pending)->count()
            + $this->videoGenerations()->whereIn(column: 'status', values: $pending)->count()
            + $this->audioGenerations()->whereIn(column: 'status', values: $pending)->count();
    }

    /**
     * Сколько мест в галерее занято. Свободные места считаются от предела
     * `MAX_GALLERY_IMAGES`.
     */
    public function galleryImagesCount(): int
    {
        return $this->media()
            ->where(column: 'collection_name', operator: '=', value: self::GALLERY_COLLECTION)
            ->count();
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
     * Открыт ли аккаунту вход по постоянному коду. Признак и код независимы:
     * снятый признак закрывает вход, не стирая код, а включённый признак
     * без кода вход не открывает.
     */
    public function canLoginWithPermanentCode(): bool
    {
        return $this->permanent_login_code_enabled
            && $this->permanent_login_code !== null
            && $this->permanent_login_code !== '';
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
     * Допущен ли аккаунт в служебную часть: незаблокированный обладатель системной
     * роли либо права входа. Условие одно на панель Filament и панель очередей,
     * чтобы два входа в служебную часть не разъехались.
     */
    public function canAccessAdministration(): bool
    {
        if ($this->isBlocked()) {
            return false;
        }

        return $this->isAdministrator()
            || $this->checkPermissionTo(permission: Permission::AdminAccess->value, guardName: Permission::GUARD);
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
