<?php

declare(strict_types=1);

namespace App\Actions\Audio;

use App\Data\Audio\AudioModelOptionData;
use App\Data\Audio\AudioVoiceOptionData;
use App\Enums\AudioDurationSource;
use App\Enums\AudioKind;
use App\Enums\AudioOperation;
use App\Enums\AudioPriceFormula;
use App\Enums\AudioRangeForm;
use App\Enums\ModelProviderStatus;
use App\Models\AudioModel;
use App\Models\AudioVoice;
use Lorisleiva\Actions\Concerns\AsAction;
use Spatie\MediaLibrary\MediaCollections\Models\Media;

/**
 * Модели выбранного вида, доступные для новой генерации, с примерной ценой
 * при значениях по умолчанию, и голоса выбранной модели. Выключенные
 * и недоступные модели в выбор не попадают, как и модель, цену которой
 * посчитать нельзя.
 *
 * У видов, начинающихся с готового файла, значений по умолчанию нет вовсе:
 * число единиц даёт сам файл. Поэтому цена модели, тарифицируемой за время,
 * объявляется за минуту записи — единицей счёта, а не подставляемым в форму
 * значением; у модели с ценой за генерацию она объявляется за генерацию,
 * потому что длительность на неё не влияет. У модели, которой провайдер
 * выставляет счёт за заказанную парой чисел работу, единицей счёта названа
 * минута достройки или участка: длина записи в счёт там не входит.
 *
 * У изменения аудио перечень дополнительно сужается операцией: пользователь
 * выбирает её до модели, и модели других операций ему не предлагаются.
 */
final class ListAvailableAudioModels
{
    use AsAction;

    /**
     * Длина текста, за которую объявляется цена модели, тарифицируемой
     * за тысячу знаков: ровно одна единица тарификации.
     */
    private const int NEUTRAL_PROMPT_CHARACTERS = 1000;

    /**
     * Длительность, подставляемая в форму, если модель её предлагает.
     * Границы модели важнее: значение вписывается в них.
     */
    private const int PREFERRED_DURATION_SECONDS = 30;

    /**
     * Длительность, за которую объявляется цена модели, считающей единицы
     * по загруженной записи. В форме такого поля нет — длину даёт сам
     * файл, — но выбор модели обязан называть цену до загрузки, и минута
     * записи здесь единица счёта, а не подставляемое значение.
     */
    private const int REFERENCE_SOURCE_SECONDS = 60;

    public function __construct(private readonly EstimateAudioGenerationPrice $estimatePrice) {}

    /**
     * @param  AudioOperation|null  $operation  операция изменения аудио, если вид её выбирает
     * @return array<int, AudioModelOptionData>
     */
    public function handle(AudioKind $kind, ?AudioOperation $operation = null): array
    {
        $options = [];

        $query = AudioModel::query()
            ->where(column: 'kind', operator: '=', value: $kind)
            ->where(column: 'is_listed', operator: '=', value: true)
            ->where(column: 'is_active', operator: '=', value: true)
            ->where(column: 'provider_status', operator: '=', value: ModelProviderStatus::Available);

        if ($kind->usesOperation() && $operation instanceof AudioOperation) {
            $query->where(column: 'operation', operator: '=', value: $operation);
        }

        $audioModels = $query
            ->orderBy('sort_order')
            ->orderBy('id')
            ->get();

        foreach ($audioModels as $audioModel) {
            $option = $this->option($audioModel);

            if ($option instanceof AudioModelOptionData) {
                $options[] = $option;
            }
        }

        return $options;
    }

    /**
     * Голоса модели, годные для новой генерации. Язык отбирает список:
     * многоязычный голос предлагается для любого языка.
     *
     * @return array<int, AudioVoiceOptionData>
     */
    public function voices(AudioModel $audioModel, ?string $language = null): array
    {
        if (! $audioModel->acceptsVoice()) {
            return [];
        }

        $voices = $audioModel->voices()
            ->with('media')
            ->where(column: 'is_listed', operator: '=', value: true)
            ->where(column: 'is_active', operator: '=', value: true)
            ->orderBy('sort_order')
            ->orderBy('id')
            ->get();

        $options = [];

        foreach ($voices as $voice) {
            if (! $voice->isAvailableForNewRequests()) {
                continue;
            }

            if ($language !== null && ! $voice->speaksLanguage($language)) {
                continue;
            }

            $options[] = new AudioVoiceOptionData(
                id: $voice->id,
                name: $voice->displayName(),
                language: $voice->language,
                previewUrl: $this->previewUrlOf($voice),
            );
        }

        return $options;
    }

    /**
     * Языки, на которых говорят голоса модели: ими отбирается список
     * в форме. Многоязычные голоса своего языка не добавляют.
     *
     * @return array<int, string>
     */
    public function languages(AudioModel $audioModel): array
    {
        if (! $audioModel->acceptsVoice()) {
            return [];
        }

        $languages = $audioModel->voices()
            ->where(column: 'is_listed', operator: '=', value: true)
            ->where(column: 'is_active', operator: '=', value: true)
            ->whereNotNull('language')
            ->distinct()
            ->orderBy('language')
            ->pluck('language')
            ->all();

        return array_values(array_filter(
            array: $languages,
            callback: static fn (mixed $language): bool => is_string($language) && $language !== '',
        ));
    }

    /**
     * Длительность, подставляемая в форму: привычные полминуты, вписанные
     * в границы модели. Модель, длительности не предлагающая, её не задаёт.
     */
    public function defaultDurationSeconds(AudioModel $audioModel): ?int
    {
        if (! $audioModel->offersDuration()) {
            return null;
        }

        return min((int) $audioModel->duration_max, max((int) $audioModel->duration_min, self::PREFERRED_DURATION_SECONDS));
    }

    /**
     * Адрес образца звучания голоса.
     */
    private function previewUrlOf(AudioVoice $voice): ?string
    {
        if (! $voice->hasPreview()) {
            return null;
        }

        $preview = $voice->previewAudio();

        return $preview instanceof Media ? $preview->getUrl() : null;
    }

    /**
     * Модель в выборе пользователя или `null`, если её цену посчитать нельзя.
     */
    private function option(AudioModel $audioModel): ?AudioModelOptionData
    {
        if (! $audioModel->isAvailableForNewRequests()) {
            return null;
        }

        $durationSeconds = $this->defaultDurationSeconds($audioModel);

        $estimatedPrice = $this->estimatePrice->handle(
            audioModel: $audioModel,
            promptCharacters: $audioModel->acceptsPrompt() ? self::NEUTRAL_PROMPT_CHARACTERS : 0,
            durationSeconds: $audioModel->readsDurationFromSourceFile()
                ? self::REFERENCE_SOURCE_SECONDS
                : $durationSeconds,
        );

        if ($estimatedPrice === null) {
            return null;
        }

        return new AudioModelOptionData(
            id: $audioModel->id,
            name: $audioModel->displayName(),
            description: $audioModel->displayDescription(),
            kind: $audioModel->kind,
            operation: $audioModel->operation,
            estimatedPrice: $estimatedPrice,
            priceBasisLabel: $this->priceBasisLabel(audioModel: $audioModel, durationSeconds: $durationSeconds),
            acceptsVoice: $audioModel->acceptsVoice(),
            acceptsLyrics: $audioModel->acceptsLyrics(),
            offersDuration: $audioModel->offersDuration(),
            durationMin: $audioModel->duration_min,
            durationMax: $audioModel->duration_max,
            defaultDurationSeconds: $durationSeconds,
            maxPromptCharacters: $audioModel->max_prompt_characters,
        );
    }

    /**
     * За что объявлена примерная цена модели. Основание даёт формула,
     * а не источник длительности: у модели с ценой за генерацию длительность
     * на сумму не влияет, и подпись о минуте обещала бы пользователю зря,
     * что короткий файл обойдётся дешевле. У двухступенчатой модели названы
     * обе ступени: в объявленную сумму входит и подготовка образца. Длина
     * образца на неё не влияет — провайдер берёт за подготовку одну единицу
     * на любой образец, — поэтому подпись о минуте образца тут обещала бы
     * зря то же самое.
     */
    private function priceBasisLabel(AudioModel $audioModel, ?int $durationSeconds): string
    {
        $basis = match ($audioModel->price_rule?->formula) {
            AudioPriceFormula::PerKilocharacter => 'за 1000 знаков',
            AudioPriceFormula::PerSecond, AudioPriceFormula::PerMinute => match ($audioModel->duration_source) {
                AudioDurationSource::SourceFile => $this->sourceMinuteLabel($audioModel),
                AudioDurationSource::Range => $this->rangeMinuteLabel($audioModel),
                AudioDurationSource::Parameter => 'за '.$durationSeconds.' с',
            },
            default => 'за генерацию',
        };

        return $audioModel->requiresPreparation() ? $basis.' и подготовку образца' : $basis;
    }

    /**
     * Единица счёта моделей, считающих время по самому исходному файлу.
     */
    private function sourceMinuteLabel(AudioModel $audioModel): string
    {
        return $audioModel->source_file_kind?->isVideo() === true ? 'за минуту ролика' : 'за минуту записи';
    }

    /**
     * Единица счёта моделей, которым провайдер выставляет счёт за заказанную
     * парой чисел работу: достроенное время у продления и заменённый участок
     * у достройки внутри записи.
     */
    private function rangeMinuteLabel(AudioModel $audioModel): string
    {
        return $audioModel->rangeForm() === AudioRangeForm::Segment ? 'за минуту участка' : 'за минуту достройки';
    }
}
