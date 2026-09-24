<?php

declare(strict_types=1);

namespace App\Actions\Audio;

use App\Data\Audio\AudioModelSyncResultData;
use App\Data\Audio\AudioPreparationRuleData;
use App\Data\Audio\AudioPriceRuleData;
use App\Data\Audio\AudioVoiceSyncTallyData;
use App\Data\Provider\AudioModelDescriptionData;
use App\Data\Provider\AudioVoiceDescriptionData;
use App\Enums\AudioKind;
use App\Enums\AudioSourceFileKind;
use App\Enums\AudioVoicePreviewState;
use App\Enums\AudioVoiceSource;
use App\Enums\MediaSourceFileField;
use App\Enums\ModelProvider;
use App\Enums\ModelProviderStatus;
use App\Enums\QueueName;
use App\Integrations\Contracts\MediaProvider;
use App\Models\AudioModel;
use App\Models\AudioVoice;
use App\Support\AudioPriceRules;
use App\Support\AudioVoiceIdentifier;
use Illuminate\Console\Command;
use Illuminate\Contracts\Queue\ShouldBeUnique;
use Illuminate\Database\Eloquent\Builder;
use Lorisleiva\Actions\Concerns\AsAction;
use Lorisleiva\Actions\Decorators\JobDecorator;
use Psr\Log\LoggerInterface;

/**
 * Синхронизация каталога аудио-моделей и справочника голосов с провайдером.
 * Обновляет данные провайдера и переносит в каталог вид записи и формулу
 * количества единиц из перечня приложения: виды категория провайдера
 * не различает, а формулу он публикует только текстом. Активность, наценку,
 * название, описание и порядок задаёт администратор, и синхронизация
 * их не затрагивает. Недоступность провайдера оставляет каталог на последних
 * известных данных.
 *
 * Модель, которую приложение не умеет ни запустить, ни посчитать, —
 * без формулы, без цены провайдера, с видом, не объявленным перечнем,
 * без поля длительности там, где формула считает по ней, без поля исходного
 * файла у видов, которые с него начинаются, или без поля текста у остальных
 * видов — не импортируется: новой записи для неё не создаётся, а ранее
 * импортированная сохраняется ради истории и лишь помечается
 * неподдерживаемой.
 *
 * У двухступенчатой модели синхронизация снимает цену и по подготовительному
 * эндпоинту: своей записи каталога он не заводит, но без его цены и без поля,
 * которым слепок голоса подставляется во вторую ступень, объявить цену
 * генерации нечем.
 */
final class SyncAudioModels implements ShouldBeUnique
{
    use AsAction;

    /** Срок задачи: длиннее суммы таймаутов её запросов метаданных и цен у провайдера. Секунды. */
    public const int JOB_TIMEOUT_SECONDS = 120;

    /**
     * Срок блокировки уникальности: переживает саму задачу с запасом
     * на ожидание в очереди. Секунды.
     */
    public const int JOB_UNIQUE_FOR_SECONDS = self::JOB_TIMEOUT_SECONDS + 60;

    public function __construct(
        private readonly MediaProvider $mediaProvider,
        private readonly AudioPriceRules $priceRules,
        private readonly LoggerInterface $logger,
    ) {}

    public function handle(): AudioModelSyncResultData
    {
        $modelCodes = $this->priceRules->listedModelCodes();
        $preparationModelCodes = $this->priceRules->preparationModelCodes();
        $catalog = $this->mediaProvider->audioModelDescriptions([...$modelCodes, ...$preparationModelCodes]);

        if (! $catalog->isAvailable) {
            return AudioModelSyncResultData::unavailable();
        }

        $unlisted = $this->unlistRemovedModels($modelCodes);
        $preparations = $this->preparationDescriptions(
            descriptions: $catalog->descriptions,
            preparationModelCodes: $preparationModelCodes,
        );
        $created = 0;
        $updated = 0;
        $voicesCreated = 0;
        $voicesUnlisted = 0;
        $unsupportedModelCodes = $this->listedOnly(
            modelCodes: $catalog->unsupportedModelCodes,
            listedModelCodes: $modelCodes,
        );

        foreach ($catalog->descriptions as $description) {
            if (! in_array(needle: $description->modelCode, haystack: $modelCodes, strict: true)) {
                continue;
            }

            $kind = $this->priceRules->kindOf($description->modelCode);
            $rule = $this->priceRules->forModel($description->modelCode);

            if (! $kind instanceof AudioKind || ! $rule instanceof AudioPriceRuleData) {
                $unsupportedModelCodes[] = $description->modelCode;

                continue;
            }

            $preparation = $this->priceRules->preparationOf($description->modelCode);
            $preparationDescription = $preparation instanceof AudioPreparationRuleData
                ? ($preparations[$preparation->modelCode] ?? null)
                : null;

            $isSupported = $this->isSupported(
                description: $description,
                kind: $kind,
                rule: $rule,
                preparation: $preparation,
                preparationDescription: $preparationDescription,
            );

            if (! $isSupported) {
                $unsupportedModelCodes[] = $description->modelCode;

                continue;
            }

            $this->reportPriceDivergence(description: $description, rule: $rule);

            if ($preparation instanceof AudioPreparationRuleData && $preparationDescription instanceof AudioModelDescriptionData) {
                $this->reportPriceDivergence(description: $preparationDescription, rule: $preparation->priceRule);
            }

            $audioModel = $this->store(
                description: $description,
                kind: $kind,
                rule: $rule,
                preparation: $preparation,
                preparationDescription: $preparationDescription,
            );

            $audioModel->wasRecentlyCreated ? $created++ : $updated++;

            $sync = $this->storeVoices(audioModel: $audioModel, description: $description);

            $voicesCreated += $sync->voicesCreated;
            $voicesUnlisted += $sync->voicesUnlisted;
        }

        $missingModelCodes = $this->listedOnly(
            modelCodes: $catalog->missingModelCodes,
            listedModelCodes: $modelCodes,
        );

        return AudioModelSyncResultData::completed(
            created: $created,
            updated: $updated,
            missing: $this->markUnavailable(modelCodes: $missingModelCodes, status: ModelProviderStatus::Missing),
            unsupported: $this->markUnavailable(modelCodes: $unsupportedModelCodes, status: ModelProviderStatus::Unsupported),
            unlisted: $unlisted,
            voicesCreated: $voicesCreated,
            voicesUnlisted: $voicesUnlisted,
        );
    }

    /**
     * Описания подготовительных эндпоинтов по их коду. Записей каталога они
     * не заводят: своей ступенью они принадлежат основной модели, а нужны
     * от них цена за единицу и поле, которым уходит образец.
     *
     * @param  array<int, AudioModelDescriptionData>  $descriptions
     * @param  array<int, string>  $preparationModelCodes
     * @return array<string, AudioModelDescriptionData>
     */
    private function preparationDescriptions(array $descriptions, array $preparationModelCodes): array
    {
        $found = [];

        foreach ($descriptions as $description) {
            if (in_array(needle: $description->modelCode, haystack: $preparationModelCodes, strict: true)) {
                $found[$description->modelCode] = $description;
            }
        }

        return $found;
    }

    /**
     * Коды, у которых есть своя запись каталога. Подготовительный эндпоинт,
     * которого у провайдера не оказалось, отдельной записи не гасит: он гасит
     * саму двухступенчатую модель, и это решает проверка поддержки.
     *
     * @param  array<int, string>  $modelCodes
     * @param  array<int, string>  $listedModelCodes
     * @return array<int, string>
     */
    private function listedOnly(array $modelCodes, array $listedModelCodes): array
    {
        return array_values(array_filter(
            array: $modelCodes,
            callback: static fn (string $modelCode): bool => in_array(
                needle: $modelCode,
                haystack: $listedModelCodes,
                strict: true,
            ),
        ));
    }

    /**
     * Умеет ли приложение запустить и посчитать эту модель. Запуск требует
     * поля, которым модель принимает свой вход: у видов, начинающихся
     * с готового файла, это поле файла, у остальных — поле основного текста.
     * Модели, говорящей голосом с образца, нужно и то и другое: текст
     * она озвучивает, а голос берёт с записи.
     *
     * Расчёт требует длительности там, где формула считает по ней: её даёт
     * либо собственное поле модели, либо загруженный файл. У двухступенчатой
     * модели к этому добавляются цена подготовительного эндпоинта и поле,
     * которым слепок голоса подставляется во вторую ступень.
     */
    private function isSupported(
        AudioModelDescriptionData $description,
        AudioKind $kind,
        AudioPriceRuleData $rule,
        ?AudioPreparationRuleData $preparation,
        ?AudioModelDescriptionData $preparationDescription,
    ): bool {
        $requiresSourceFile = $this->sourceFileKindOf(
            modelCode: $description->modelCode,
            kind: $kind,
        ) instanceof AudioSourceFileKind;

        if ($requiresSourceFile && ! $this->sourceFileFieldOf(
            description: $description,
            preparationDescription: $preparationDescription,
        ) instanceof MediaSourceFileField) {
            return false;
        }

        if (! $requiresSourceFile && $description->promptField === null) {
            return false;
        }

        if ($kind->usesVoice() && $description->promptField === null) {
            return false;
        }

        if ($preparation instanceof AudioPreparationRuleData && ! $this->hasPreparation(
            description: $description,
            preparationDescription: $preparationDescription,
        )) {
            return false;
        }

        if (! $rule->formula->requiresDuration()) {
            return true;
        }

        return $kind->durationSource()->isSourceFile()
            ? $requiresSourceFile
            : $description->offersDuration();
    }

    /**
     * Что модель принимает исходным файлом. Виду, который с файла
     * начинается, это известно самому; у озвучки образец объявляет перечень
     * приложения: справочником голосов говорит не всякая её модель.
     */
    private function sourceFileKindOf(string $modelCode, AudioKind $kind): ?AudioSourceFileKind
    {
        return $this->priceRules->sourceFileKindOf($modelCode) ?? $kind->defaultSourceFileKind();
    }

    /**
     * Поле, которым уходит исходный файл. У двухступенчатой модели образец
     * принимает первая ступень: у второй поля для него нет вовсе, ей
     * достаётся уже готовый слепок голоса.
     */
    private function sourceFileFieldOf(
        AudioModelDescriptionData $description,
        ?AudioModelDescriptionData $preparationDescription,
    ): ?MediaSourceFileField {
        return $preparationDescription instanceof AudioModelDescriptionData
            ? $preparationDescription->sourceFileField
            : $description->sourceFileField;
    }

    /**
     * Готова ли подготовительная ступень к запуску: провайдер отдал её цену,
     * она принимает образец своим полем, а основная модель принимает слепок
     * голоса своим.
     */
    private function hasPreparation(
        AudioModelDescriptionData $description,
        ?AudioModelDescriptionData $preparationDescription,
    ): bool {
        return $preparationDescription instanceof AudioModelDescriptionData
            && $preparationDescription->sourceFileField instanceof MediaSourceFileField
            && $description->preparationResultField !== null;
    }

    /**
     * Расхождение пришедшего от провайдера с объявленным перечнем. Модель
     * при этом не гасится и считается по цене провайдера: ночная смена цены
     * не должна убирать модель у пользователей, а перекос списаний поймает
     * суточная сверка.
     */
    private function reportPriceDivergence(AudioModelDescriptionData $description, AudioPriceRuleData $rule): void
    {
        $unitMatches = mb_strtolower($description->billingUnit) === mb_strtolower($rule->expectedUnit);

        if ($unitMatches && $description->unitPrice === $rule->expectedUnitPrice) {
            return;
        }

        $this->logger->warning(message: 'Единица или цена провайдера разошлись с объявленными формулой расчёта.', context: [
            'model_code' => $description->modelCode,
            'expected_unit' => $rule->expectedUnit,
            'expected_unit_price' => $rule->expectedUnitPrice,
            'provider_unit' => $description->billingUnit,
            'provider_unit_price' => $description->unitPrice,
        ]);
    }

    /**
     * Сохранить данные провайдера, вид, операцию, формулу расчёта
     * и подготовительную ступень.
     */
    private function store(
        AudioModelDescriptionData $description,
        AudioKind $kind,
        AudioPriceRuleData $rule,
        ?AudioPreparationRuleData $preparation,
        ?AudioModelDescriptionData $preparationDescription,
    ): AudioModel {
        $stored = $this->query()
            ->where(column: 'model_code', operator: '=', value: $description->modelCode)
            ->first();

        $audioModel = $stored ?? new AudioModel;

        $sourceFileKind = $this->sourceFileKindOf(modelCode: $description->modelCode, kind: $kind);

        $audioModel->provider = ModelProvider::Fal;
        $audioModel->model_code = $description->modelCode;
        $audioModel->kind = $kind;
        $audioModel->operation = $kind->usesOperation()
            ? $this->priceRules->operationOf($description->modelCode)
            : null;
        $audioModel->range_form = $kind->usesOperation() ? $description->rangeForm : null;
        $audioModel->range_start_field = $kind->usesOperation() ? $description->rangeStartField : null;
        $audioModel->range_end_field = $kind->usesOperation() ? $description->rangeEndField : null;
        $audioModel->provider_name = $this->priceRules->nameOf($description->modelCode) ?? $description->name;
        $audioModel->provider_description = $description->description;
        $audioModel->provider_status = $description->isDeprecated
            ? ModelProviderStatus::Deprecated
            : ModelProviderStatus::Available;
        $audioModel->is_listed = true;
        $audioModel->price_rule = $rule;
        $audioModel->duration_source = $this->priceRules->durationSourceOf($description->modelCode)
            ?? $kind->durationSource();
        $audioModel->provider_billing_unit = $description->billingUnit;
        $audioModel->provider_unit_price = $description->unitPrice;
        $audioModel->preparation_model_code = $preparation?->modelCode;
        $audioModel->preparation_price_rule = $preparation?->priceRule;
        $audioModel->preparation_provider_billing_unit = $preparationDescription?->billingUnit;
        $audioModel->preparation_provider_unit_price = $preparationDescription?->unitPrice;
        $audioModel->preparation_result_field = $preparation instanceof AudioPreparationRuleData
            ? $description->preparationResultField
            : null;
        $audioModel->prompt_field = $description->promptField;
        $audioModel->requires_prompt = $this->priceRules->isPromptRequiredOf($description->modelCode);
        $audioModel->source_file_kind = $sourceFileKind;
        $audioModel->source_file_field = $sourceFileKind instanceof AudioSourceFileKind
            ? $this->sourceFileFieldOf(description: $description, preparationDescription: $preparationDescription)
            : null;
        $audioModel->lyrics_field = $description->lyricsField;
        $audioModel->requires_lyrics = $description->lyricsField !== null
            && $this->priceRules->isLyricsRequiredOf($description->modelCode);
        $audioModel->voice_field = $kind->usesVoice() && ! $sourceFileKind instanceof AudioSourceFileKind
            ? $description->voiceField
            : null;
        $audioModel->duration_field = $description->durationField;
        $audioModel->duration_unit = $description->durationUnit;
        $audioModel->duration_min = $description->durationMin;
        $audioModel->duration_max = $description->durationMax
            ?? $this->priceRules->sourceSecondsMaxOf($description->modelCode);
        $audioModel->max_prompt_characters = $description->maxPromptCharacters;
        $audioModel->synced_at = now();

        $audioModel->save();

        return $audioModel;
    }

    /**
     * Перенести перечень голосов модели в справочник. Голос, исчезнувший
     * из перечня, не удаляется: на нём остаются генерации. Он теряет признак
     * присутствия и перестаёт предлагаться в форме, а редактируемые
     * администратором имя, активность и порядок синхронизация не трогает.
     */
    private function storeVoices(AudioModel $audioModel, AudioModelDescriptionData $description): AudioVoiceSyncTallyData
    {
        if (! $audioModel->acceptsVoice()) {
            return new AudioVoiceSyncTallyData(
                voicesCreated: 0,
                voicesUnlisted: $this->unlistVoices($audioModel),
            );
        }

        $voices = $this->voicesOf(audioModel: $audioModel, description: $description);
        $created = 0;

        foreach ($voices as $order => $voice) {
            $stored = $audioModel->voices()
                ->where(column: 'voice_id', operator: '=', value: $voice->voiceId)
                ->first();

            $isNew = ! $stored instanceof AudioVoice;
            $record = $stored ?? new AudioVoice;

            if ($isNew) {
                $record->audioModel()->associate($audioModel);
                $record->voice_id = $voice->voiceId;
                $record->sort_order = $order;
                $record->is_active = true;
                $record->preview_state = AudioVoicePreviewState::Pending;
                $created++;
            }

            $record->provider_name = $voice->name;
            $record->language = $voice->language;
            $record->source = $this->sourceOf($audioModel);
            $record->is_listed = true;
            $record->synced_at = now();

            $record->save();
        }

        $unlisted = $audioModel->voices()
            ->where(column: 'is_listed', operator: '=', value: true)
            ->whereNotIn(column: 'voice_id', values: array_map(
                static fn (AudioVoiceDescriptionData $voice): string => $voice->voiceId,
                $voices,
            ))
            ->update(['is_listed' => false]);

        return new AudioVoiceSyncTallyData(voicesCreated: $created, voicesUnlisted: $unlisted);
    }

    /**
     * Снять с перечня все голоса модели, которая голосом из справочника
     * больше не говорит: перейдя на голос с образца или сменив вид, она
     * своих прежних голосов не предлагает, а образцы им снимать нечем.
     * Записи остаются ради генераций, сделанных на них раньше.
     */
    private function unlistVoices(AudioModel $audioModel): int
    {
        return $audioModel->voices()
            ->where(column: 'is_listed', operator: '=', value: true)
            ->update(['is_listed' => false]);
    }

    /**
     * Перечень голосов модели: заданный владельцем, а без него — объявленный
     * схемой. Заданный руками перечень проверяет сам провайдер при съёмке
     * образцов звучания.
     *
     * Имя и язык оба источника получают одним разбором идентификатора:
     * голос не должен зависеть от того, объявил его провайдер или перечень
     * приложения.
     *
     * @return array<int, AudioVoiceDescriptionData>
     */
    private function voicesOf(AudioModel $audioModel, AudioModelDescriptionData $description): array
    {
        $declared = $this->priceRules->voicesOf($audioModel->model_code);

        if ($declared === []) {
            return $description->voices;
        }

        return array_map(
            static fn (string $voiceId): AudioVoiceDescriptionData => AudioVoiceIdentifier::describe($voiceId),
            $declared,
        );
    }

    /**
     * Откуда взят перечень голосов модели.
     */
    private function sourceOf(AudioModel $audioModel): AudioVoiceSource
    {
        return $this->priceRules->voicesOf($audioModel->model_code) === []
            ? AudioVoiceSource::ProviderSchema
            : AudioVoiceSource::ApplicationSettings;
    }

    /**
     * Модель перечня, которой у провайдера нет или которую приложение
     * не поддерживает, для новых запросов недоступна. Её прежние данные
     * сохраняются: запись нужна истории генераций и связанных списаний.
     *
     * @param  array<int, string>  $modelCodes
     */
    private function markUnavailable(array $modelCodes, ModelProviderStatus $status): int
    {
        if ($modelCodes === []) {
            return 0;
        }

        return $this->query()
            ->whereIn(column: 'model_code', values: $modelCodes)
            ->update([
                'provider_status' => $status,
                'is_listed' => true,
                'synced_at' => now(),
            ]);
    }

    /**
     * Модель, убранная из перечня приложения, из каталога не исчезает:
     * она теряет признак перечня и больше не принимает новых запросов.
     *
     * @param  array<int, string>  $modelCodes
     */
    private function unlistRemovedModels(array $modelCodes): int
    {
        return $this->query()
            ->where(column: 'is_listed', operator: '=', value: true)
            ->whereNotIn(column: 'model_code', values: $modelCodes)
            ->update(['is_listed' => false]);
    }

    /**
     * Записи каталога этого провайдера.
     *
     * @return Builder<AudioModel>
     */
    private function query(): Builder
    {
        return AudioModel::query()->where(column: 'provider', operator: '=', value: ModelProvider::Fal);
    }

    /**
     * Поставить синхронизацию каталога аудио в очередь. Работу выполняет
     * воркер: событие расписания на сетевой обход каталога своего процесса
     * не тратит.
     */
    public function dispatchJob(): void
    {
        self::dispatch();
    }

    /**
     * Очередь аудио: всплеск соседнего домена её воркеров не занимает.
     * Повторных попыток нет: недоступный провайдер оставляет каталог
     * на прежних данных, и это исход синхронизации, а не сбой задачи.
     */
    public function configureJob(JobDecorator $job): void
    {
        $job->onQueue(QueueName::Audio->value)->setTries(1)->setTimeout(self::JOB_TIMEOUT_SECONDS);
    }

    /**
     * Предмет задачи — само действие: параметров у неё нет, поэтому
     * в очереди живёт не больше одной синхронизации каталога аудио.
     */
    public function getJobUniqueId(): string
    {
        return self::class;
    }

    public function getJobUniqueFor(): int
    {
        return self::JOB_UNIQUE_FOR_SECONDS;
    }

    public function asJob(): void
    {
        $this->handle();
    }

    public function getCommandSignature(): string
    {
        return 'audio-models:sync';
    }

    public function getCommandDescription(): string
    {
        return 'Синхронизировать каталог аудио-моделей и перечни голосов с провайдером';
    }

    public function asCommand(Command $command): int
    {
        $result = $this->handle();

        if (! $result->isProviderAvailable) {
            $command->error('Провайдер недоступен: каталог оставлен на прежних данных.');

            return Command::FAILURE;
        }

        $command->info(sprintf(
            'Каталог синхронизирован: создано %d, обновлено %d, недоступно %d, не поддерживается %d, снято с перечня %d.',
            $result->created,
            $result->updated,
            $result->missing,
            $result->unsupported,
            $result->unlisted,
        ));

        $command->info(sprintf(
            'Голоса: заведено %d, снято с перечня %d.',
            $result->voicesCreated,
            $result->voicesUnlisted,
        ));

        return Command::SUCCESS;
    }
}
