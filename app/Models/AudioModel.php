<?php

declare(strict_types=1);

namespace App\Models;

use App\Data\Audio\AudioPriceRuleData;
use App\Enums\AudioDurationSource;
use App\Enums\AudioDurationUnit;
use App\Enums\AudioKind;
use App\Enums\AudioOperation;
use App\Enums\AudioRangeForm;
use App\Enums\AudioSourceFileKind;
use App\Enums\MediaSourceFileField;
use App\Enums\ModelProvider;
use App\Enums\ModelProviderStatus;
use Carbon\CarbonImmutable;
use Database\Factories\AudioModelFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * Запись каталога аудио-моделей. Одна запись — один эндпоинт провайдера,
 * поэтому вид — озвучка, музыка, эффекты, расшифровка, изменение аудио или
 * звук к видео — является её свойством: категория провайдера этих видов
 * не различает. Тем же свойством записи стоят операция над готовым треком
 * и вид принимаемого исходного файла.
 *
 * Провайдерские поля перезаписывает синхронизация, наши — активность,
 * наценку, название, описание и порядок — она не трогает. Цена за единицу
 * хранится в тысячных долях копейки, а формула количества единиц — правилом
 * расчёта.
 *
 * @property int $id
 * @property ModelProvider $provider
 * @property string $model_code
 * @property AudioKind $kind
 * @property AudioOperation|null $operation
 * @property AudioRangeForm|null $range_form
 * @property string|null $range_start_field
 * @property string|null $range_end_field
 * @property string $provider_name
 * @property string|null $provider_description
 * @property ModelProviderStatus $provider_status
 * @property bool $is_listed
 * @property bool $is_active
 * @property int|null $markup_percent
 * @property string|null $name
 * @property string|null $description
 * @property int $sort_order
 * @property AudioPriceRuleData|null $price_rule
 * @property AudioDurationSource $duration_source
 * @property string|null $provider_billing_unit
 * @property int|null $provider_unit_price
 * @property string|null $preparation_model_code
 * @property AudioPriceRuleData|null $preparation_price_rule
 * @property string|null $preparation_provider_billing_unit
 * @property int|null $preparation_provider_unit_price
 * @property string|null $preparation_result_field
 * @property string|null $prompt_field
 * @property bool $requires_prompt
 * @property MediaSourceFileField|null $source_file_field
 * @property AudioSourceFileKind|null $source_file_kind
 * @property string|null $lyrics_field
 * @property bool $requires_lyrics
 * @property string|null $voice_field
 * @property string|null $duration_field
 * @property AudioDurationUnit|null $duration_unit
 * @property int|null $duration_min
 * @property int|null $duration_max
 * @property int|null $max_prompt_characters
 * @property CarbonImmutable|null $synced_at
 * @property CarbonImmutable|null $created_at
 * @property CarbonImmutable|null $updated_at
 * @property-read Collection<int, AudioVoice> $voices
 * @property-read Collection<int, AudioGeneration> $generations
 */
#[Fillable([
    'provider',
    'model_code',
    'kind',
    'operation',
    'range_form',
    'range_start_field',
    'range_end_field',
    'provider_name',
    'provider_description',
    'provider_status',
    'is_listed',
    'is_active',
    'markup_percent',
    'name',
    'description',
    'sort_order',
    'price_rule',
    'duration_source',
    'provider_billing_unit',
    'provider_unit_price',
    'preparation_model_code',
    'preparation_price_rule',
    'preparation_provider_billing_unit',
    'preparation_provider_unit_price',
    'preparation_result_field',
    'prompt_field',
    'requires_prompt',
    'source_file_field',
    'source_file_kind',
    'lyrics_field',
    'requires_lyrics',
    'voice_field',
    'duration_field',
    'duration_unit',
    'duration_min',
    'duration_max',
    'max_prompt_characters',
    'synced_at',
])]
final class AudioModel extends Model
{
    /** @use HasFactory<AudioModelFactory> */
    use HasFactory;

    /**
     * Get the attributes that should be cast.
     *
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'provider' => ModelProvider::class,
            'kind' => AudioKind::class,
            'operation' => AudioOperation::class,
            'range_form' => AudioRangeForm::class,
            'requires_prompt' => 'boolean',
            'requires_lyrics' => 'boolean',
            'provider_status' => ModelProviderStatus::class,
            'is_listed' => 'boolean',
            'is_active' => 'boolean',
            'markup_percent' => 'integer',
            'sort_order' => 'integer',
            'price_rule' => AudioPriceRuleData::class,
            'duration_source' => AudioDurationSource::class,
            'provider_unit_price' => 'integer',
            'preparation_price_rule' => AudioPriceRuleData::class,
            'preparation_provider_unit_price' => 'integer',
            'source_file_field' => MediaSourceFileField::class,
            'source_file_kind' => AudioSourceFileKind::class,
            'duration_unit' => AudioDurationUnit::class,
            'duration_min' => 'integer',
            'duration_max' => 'integer',
            'max_prompt_characters' => 'integer',
            'synced_at' => 'datetime',
        ];
    }

    /**
     * Голоса модели. Перечень принадлежит модели: один и тот же
     * идентификатор голоса у разных моделей — разные голоса.
     *
     * @return HasMany<AudioVoice, $this>
     */
    public function voices(): HasMany
    {
        return $this->hasMany(AudioVoice::class);
    }

    /**
     * Генерации, запущенные на этой модели.
     *
     * @return HasMany<AudioGeneration, $this>
     */
    public function generations(): HasMany
    {
        return $this->hasMany(AudioGeneration::class);
    }

    /**
     * Годится ли модель для нового запроса: она есть в перечне приложения,
     * включена администратором, доступна у провайдера, у неё есть формула
     * и цена за единицу, формуле, считающей по длительности, известно, откуда
     * её брать, модели с исходным файлом — поле, которым провайдер его
     * принимает, а двухступенчатой — формула и цена её подготовки.
     */
    public function isAvailableForNewRequests(): bool
    {
        return $this->is_listed
            && $this->is_active
            && $this->provider_status->isUsable()
            && $this->price_rule instanceof AudioPriceRuleData
            && $this->provider_unit_price !== null
            && (! $this->requiresDuration() || $this->hasDurationSource())
            && (! $this->requiresSourceFile() || $this->acceptsSourceFile())
            && (! $this->requiresPreparation() || $this->hasPreparationPrice());
    }

    /**
     * Нужен ли модели исходный файл. Виду расшифровки, изменения аудио
     * и звука к видео он нужен всегда, озвучке — только там, где перечень
     * приложения объявил модель говорящей голосом с образца.
     */
    public function requiresSourceFile(): bool
    {
        return $this->kind->usesSourceFile() || $this->source_file_kind instanceof AudioSourceFileKind;
    }

    /**
     * Говорит ли модель голосом с загруженного образца. Такой модели вместо
     * списка голосов показывается загрузка записи.
     */
    public function speaksFromSample(): bool
    {
        return $this->kind === AudioKind::Speech && $this->source_file_kind instanceof AudioSourceFileKind;
    }

    /**
     * Нужны ли модели два обращения к провайдеру: первое превращает образец
     * в слепок голоса, второе озвучивает им текст.
     */
    public function requiresPreparation(): bool
    {
        return $this->preparation_model_code !== null;
    }

    /**
     * Известна ли цена ступени подготовки: без формулы или без цены
     * провайдера объявить цену генерации нечем.
     */
    public function hasPreparationPrice(): bool
    {
        return $this->preparation_price_rule instanceof AudioPriceRuleData
            && $this->preparation_provider_unit_price !== null
            && $this->preparation_result_field !== null;
    }

    /**
     * Цена провайдера за единицу подготовки в тысячных долях копейки.
     */
    public function preparationUnitPrice(): ?int
    {
        return $this->preparation_provider_unit_price;
    }

    /**
     * Название единицы тарификации у провайдера.
     */
    public function billingUnit(): ?string
    {
        return $this->provider_billing_unit;
    }

    /**
     * Цена провайдера за единицу тарификации в тысячных долях копейки.
     * Без неё генерацию посчитать нечем, и модель новых запросов не принимает.
     */
    public function unitPrice(): ?int
    {
        return $this->provider_unit_price;
    }

    /**
     * Нужна ли для расчёта длительность: она нужна формулам за секунду
     * и за минуту звучания — как основной ступени, так и подготовительной.
     * У двухступенчатой озвучки за минуту считается образец голоса, хотя
     * сама озвучка идёт за тысячу знаков.
     */
    public function requiresDuration(): bool
    {
        return ($this->price_rule?->formula->requiresDuration() ?? false)
            || ($this->preparation_price_rule?->formula->requiresDuration() ?? false);
    }

    /**
     * Предлагает ли модель выбор длительности: поле, его единица и границы
     * приходят из схемы входа вместе.
     */
    public function offersDuration(): bool
    {
        return $this->duration_field !== null
            && $this->duration_unit instanceof AudioDurationUnit
            && $this->duration_min !== null
            && $this->duration_max !== null;
    }

    /**
     * Спрашивается ли длительность у пользователя. Поле длительности есть
     * в схеме и у части моделей, начинающихся с готового файла, но выбирать
     * там нечего: длительность берётся из самого файла и в заказ не уходит,
     * поэтому показанное поле обещало бы пользователю то, чего не делает.
     */
    public function offersDurationChoice(): bool
    {
        return $this->offersDuration() && ! $this->readsDurationFromSourceFile();
    }

    /**
     * Известно ли, откуда взять длительность: у моделей, предлагающих её
     * параметром, — из их же поля, у расшифровки — из загруженной записи.
     */
    public function hasDurationSource(): bool
    {
        return $this->readsDurationFromSourceFile()
            ? $this->acceptsSourceFile()
            : $this->offersDuration();
    }

    /**
     * Читается ли длительность из исходного файла, а не из заказанной
     * величины. Читается она у всякой модели, которая начинается с готового
     * файла, — и у озвучки голосом с образца тоже, хотя её цена считается
     * по длине текста: нечитаемый файл и файл длиннее предела модели
     * к запуску не принимаются одинаково во всех таких видах, а прочитанная
     * величина показывается пользователю. У двухступенчатой модели она
     * вдобавок входит в цену: первая ступень считается по длительности
     * образца голоса.
     */
    public function readsDurationFromSourceFile(): bool
    {
        return $this->requiresSourceFile() || $this->requiresPreparation();
    }

    /**
     * Принимает ли модель исходный файл: поле для него объявлено схемой
     * входа, и без него запрос собрать нечем.
     */
    public function acceptsSourceFile(): bool
    {
        return $this->source_file_field instanceof MediaSourceFileField;
    }

    /**
     * Принимает ли модель основной текст. Расшифровка его не принимает:
     * весь её вход — загруженная запись.
     */
    public function acceptsPrompt(): bool
    {
        return $this->prompt_field !== null;
    }

    /**
     * Обязателен ли текст. Видам, которые начинаются с текста, он нужен
     * всегда; операциям переделки и продления — по смыслу самой операции;
     * отдельным моделям — потому, что их поле подсказки объявлено со своим
     * значением по умолчанию, и запрос без текста вернул бы звук из примера
     * провайдера; моделям, считающим цену по длине текста, — потому, что
     * при нуле знаков объявить цену нечем. Остальным видам с готовым файлом
     * текст не нужен вовсе.
     */
    public function requiresPrompt(): bool
    {
        if (! $this->acceptsPrompt()) {
            return false;
        }

        return ! $this->requiresSourceFile()
            || $this->requires_prompt
            || ($this->operation?->requiresPrompt() ?? false)
            || ($this->price_rule?->formula->requiresPromptLength() ?? false);
    }

    /**
     * Задаёт ли модель место работы парой чисел и какой именно: достройкой
     * к записи или участком внутри неё. Пара нужна операции продления
     * и достройки; у остальных операций её нет.
     */
    public function rangeForm(): ?AudioRangeForm
    {
        return $this->range_form instanceof AudioRangeForm
            && ($this->range_start_field !== null || $this->range_end_field !== null)
                ? $this->range_form
                : null;
    }

    /**
     * Принимает ли модель текст песни отдельным полем.
     */
    public function acceptsLyrics(): bool
    {
        return $this->lyrics_field !== null;
    }

    /**
     * Обязателен ли текст песни. Схема входа объявляет это поле
     * необязательным, а часть моделей без него отвечает отказом: тогда
     * перечень приложения объявляет его обязательным, и форма спрашивает
     * текст до запуска.
     */
    public function requiresLyrics(): bool
    {
        return $this->acceptsLyrics() && $this->requires_lyrics;
    }

    /**
     * Выбирается ли у модели голос из справочника: он есть у озвучки, и поле
     * для него обязано быть известно. Модель, говорящая голосом с образца,
     * справочника голосов не имеет — её голос приходит записью пользователя.
     */
    public function acceptsVoice(): bool
    {
        return $this->kind->usesVoice() && ! $this->speaksFromSample() && $this->voice_field !== null;
    }

    /**
     * Укладывается ли текст в предел длины, объявленный схемой модели.
     * Модель без объявленного предела принимает текст любой длины.
     */
    public function acceptsPromptLength(int $characters): bool
    {
        return $this->max_prompt_characters === null || $characters <= $this->max_prompt_characters;
    }

    /**
     * Лежит ли длительность в границах, объявленных моделью.
     */
    public function acceptsDuration(int $seconds): bool
    {
        if (! $this->offersDuration()) {
            return false;
        }

        return $seconds >= (int) $this->duration_min && $seconds <= (int) $this->duration_max;
    }

    /**
     * Укладывается ли исходный файл в то, что модель берёт за один запуск.
     * Предел объявляет либо схема входа, либо перечень приложения там, где
     * провайдер назвал его только страницей модели. Модели без предела берут
     * файл любой длины, а видов, читающих длительность из заказа, правило
     * не касается: у них длину результата выбирает пользователь.
     */
    public function acceptsSourceDuration(int $seconds): bool
    {
        if (! $this->readsDurationFromSourceFile() || $this->duration_max === null) {
            return true;
        }

        return $seconds <= $this->duration_max;
    }

    /**
     * Наценка модели или наценка по умолчанию, если своя не задана.
     */
    public function markupPercent(int $defaultMarkupPercent): int
    {
        return $this->markup_percent ?? $defaultMarkupPercent;
    }

    /**
     * Название для пользователя: наше, а без него — название провайдера.
     */
    public function displayName(): string
    {
        return $this->name ?? $this->provider_name;
    }

    /**
     * Описание для пользователя: наше, а без него — описание провайдера.
     */
    public function displayDescription(): ?string
    {
        return $this->description ?? $this->provider_description;
    }
}
