<?php

declare(strict_types=1);

namespace App\Models;

use App\Enums\AudioVoicePreviewState;
use App\Enums\AudioVoiceSource;
use Carbon\CarbonImmutable;
use Database\Factories\AudioVoiceFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Spatie\MediaLibrary\HasMedia;
use Spatie\MediaLibrary\InteractsWithMedia;
use Spatie\MediaLibrary\MediaCollections\Models\Media;

/**
 * Голос озвучки. Перечень приходит либо из схемы входа модели, либо
 * из настройки приложения, и синхронизация не затирает редактируемые
 * администратором имя, активность и порядок.
 *
 * Образец звучания провайдер не отдаёт: его снимает консольная команда
 * и прикрепляет файл к этой записи. Голос, идентификатор которого провайдер
 * при съёмке не принял, помечается неподдерживаемым и в выбор не попадает.
 *
 * @property int $id
 * @property int $audio_model_id
 * @property string $voice_id
 * @property string $provider_name
 * @property string|null $name
 * @property string|null $language
 * @property AudioVoiceSource $source
 * @property bool $is_listed
 * @property bool $is_active
 * @property int $sort_order
 * @property AudioVoicePreviewState $preview_state
 * @property CarbonImmutable|null $synced_at
 * @property CarbonImmutable|null $created_at
 * @property CarbonImmutable|null $updated_at
 * @property-read AudioModel $audioModel
 */
#[Fillable([
    'audio_model_id',
    'voice_id',
    'provider_name',
    'name',
    'language',
    'source',
    'is_listed',
    'is_active',
    'sort_order',
    'preview_state',
    'synced_at',
])]
final class AudioVoice extends Model implements HasMedia
{
    /** @use HasFactory<AudioVoiceFactory> */
    use HasFactory, InteractsWithMedia;

    /** Образец звучания, снятый командой. */
    public const string PREVIEW_COLLECTION = 'preview';

    /**
     * Get the attributes that should be cast.
     *
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'source' => AudioVoiceSource::class,
            'is_listed' => 'boolean',
            'is_active' => 'boolean',
            'sort_order' => 'integer',
            'preview_state' => AudioVoicePreviewState::class,
            'synced_at' => 'datetime',
        ];
    }

    /**
     * Образец живёт в объектном хранилище: диск приложения медиа не хранит.
     */
    public function registerMediaCollections(): void
    {
        $this->addMediaCollection(self::PREVIEW_COLLECTION)->singleFile();
    }

    /**
     * Модель, которой принадлежит голос.
     *
     * @return BelongsTo<AudioModel, $this>
     */
    public function audioModel(): BelongsTo
    {
        return $this->belongsTo(AudioModel::class);
    }

    /**
     * Годится ли голос для нового запроса: он есть в перечне, включён
     * администратором и принят провайдером при съёмке образца.
     */
    public function isAvailableForNewRequests(): bool
    {
        return $this->is_listed
            && $this->is_active
            && $this->preview_state->isSelectable();
    }

    /**
     * Многоязычный ли голос: язык не закодирован в его идентификаторе,
     * поэтому голос предлагается для любого языка.
     */
    public function isMultilingual(): bool
    {
        return $this->language === null;
    }

    /**
     * Предлагается ли голос для этого языка.
     */
    public function speaksLanguage(string $language): bool
    {
        return $this->isMultilingual() || $this->language === $language;
    }

    /**
     * Название для пользователя: наше, а без него — название провайдера.
     */
    public function displayName(): string
    {
        return $this->name ?? $this->provider_name;
    }

    /**
     * Файл образца звучания.
     */
    public function previewAudio(): ?Media
    {
        return $this->getFirstMedia(self::PREVIEW_COLLECTION);
    }

    /**
     * Есть ли у голоса образец, который можно дать послушать.
     */
    public function hasPreview(): bool
    {
        return $this->preview_state === AudioVoicePreviewState::Ready
            && $this->previewAudio() instanceof Media;
    }
}
