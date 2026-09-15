<?php

declare(strict_types=1);

namespace App\Actions\Video;

use App\Data\Provider\VideoModelDescriptionData;
use App\Data\Video\VideoModelParameterData;
use App\Data\Video\VideoModelSyncResultData;
use App\Data\Video\VideoPriceRuleData;
use App\Enums\ModelProvider;
use App\Enums\ModelProviderStatus;
use App\Enums\QueueName;
use App\Enums\VideoParameter;
use App\Integrations\Contracts\MediaProvider;
use App\Models\VideoModel;
use App\Support\VideoPriceRules;
use Illuminate\Config\Repository as Config;
use Illuminate\Console\Command;
use Illuminate\Contracts\Queue\ShouldBeUnique;
use Illuminate\Database\Eloquent\Builder;
use Lorisleiva\Actions\Concerns\AsAction;
use Lorisleiva\Actions\Decorators\JobDecorator;
use Psr\Log\LoggerInterface;
use Spatie\LaravelData\DataCollection;

/**
 * Синхронизация каталога моделей видео с провайдером. Обновляет данные
 * провайдера и переносит в каталог формулу количества единиц из настройки
 * приложения: свою формулу провайдер публикует только текстом. Активность,
 * наценку, название, описание и порядок задаёт администратор, и синхронизация
 * их не затрагивает. Недоступность провайдера оставляет каталог на последних
 * известных данных.
 *
 * Модель, которую приложение не умеет считать — без формулы, без цены
 * провайдера, с чужим режимом работы, без поля исходного файла там, где режим
 * его требует, или без выводимой длительности при расчёте за секунду, —
 * не импортируется: новой записи для неё не создаётся, а ранее импортированная
 * сохраняется ради истории и лишь помечается неподдерживаемой.
 */
final class SyncVideoModels implements ShouldBeUnique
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
        private readonly VideoPriceRules $priceRules,
        private readonly Config $config,
        private readonly LoggerInterface $logger,
    ) {}

    public function handle(): VideoModelSyncResultData
    {
        $modelCodes = $this->listedModelCodes();
        $catalog = $this->mediaProvider->videoModelDescriptions($modelCodes);

        if (! $catalog->isAvailable) {
            return VideoModelSyncResultData::unavailable();
        }

        $unlisted = $this->unlistRemovedModels($modelCodes);
        $created = 0;
        $updated = 0;
        $unsupportedModelCodes = $catalog->unsupportedModelCodes;

        foreach ($catalog->descriptions as $description) {
            $rule = $this->priceRules->forModel($description->modelCode);

            if (! $rule instanceof VideoPriceRuleData || ! $this->isCalculable(description: $description, rule: $rule)) {
                $unsupportedModelCodes[] = $description->modelCode;

                continue;
            }

            $this->reportPriceDivergence(description: $description, rule: $rule);

            $this->store(description: $description, rule: $rule) ? $created++ : $updated++;
        }

        return VideoModelSyncResultData::completed(
            created: $created,
            updated: $updated,
            missing: $this->markUnavailable(modelCodes: $catalog->missingModelCodes, status: ModelProviderStatus::Missing),
            unsupported: $this->markUnavailable(modelCodes: $unsupportedModelCodes, status: ModelProviderStatus::Unsupported),
            unlisted: $unlisted,
        );
    }

    /**
     * Коды эндпоинтов перечня приложения.
     *
     * @return array<int, string>
     */
    private function listedModelCodes(): array
    {
        return array_values(array_filter(
            array: $this->config->array('fal.video_models'),
            callback: static fn (mixed $modelCode): bool => is_string($modelCode) && $modelCode !== '',
        ));
    }

    /**
     * Умеет ли приложение объявить цену такой модели до запуска. Длительность
     * берётся из параметров модели, а у режима изменения видео — из исходного
     * ролика, длину которого приложение читает само. Расчёту по токенам нужен
     * ещё и размер кадра: его провайдер выводит из разрешения и соотношения
     * сторон.
     */
    private function isCalculable(VideoModelDescriptionData $description, VideoPriceRuleData $rule): bool
    {
        if ($rule->formula->requiresFrameSize() && ! VideoPriceRules::derivesFrameSize($description->parameters)) {
            return false;
        }

        if (! $rule->formula->requiresDuration()) {
            return true;
        }

        return VideoPriceRules::derivesDuration($description->parameters)
            || $description->mode->requiresSourceVideo();
    }

    /**
     * Расхождение пришедшего от провайдера с объявленным формулой. Модель
     * при этом не гасится и считается по цене провайдера: ночная смена цены
     * не должна убирать модель у пользователей, а перекос списаний поймает
     * суточная сверка.
     */
    private function reportPriceDivergence(VideoModelDescriptionData $description, VideoPriceRuleData $rule): void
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
     * Значения параметров, оставленные правилом. Там, где цену приложение знает
     * только для части значений, пользователю предлагаются только они.
     *
     * @param  array<int, VideoModelParameterData>  $parameters
     * @return array<int, VideoModelParameterData>
     */
    private function applyRuleValues(array $parameters, VideoPriceRuleData $rule): array
    {
        if ($rule->values === []) {
            return $parameters;
        }

        $applied = [];
        $covered = [];

        foreach ($parameters as $parameter) {
            $allowed = $rule->values[$parameter->name->value] ?? null;

            if ($allowed === null) {
                $applied[] = $parameter;

                continue;
            }

            $applied[] = new VideoModelParameterData(name: $parameter->name, values: $allowed);
            $covered[] = $parameter->name->value;
        }

        foreach ($rule->values as $parameter => $allowed) {
            $name = VideoParameter::tryFrom($parameter);

            if ($name instanceof VideoParameter && ! in_array(needle: $parameter, haystack: $covered, strict: true)) {
                $applied[] = new VideoModelParameterData(name: $name, values: $allowed);
            }
        }

        return $applied;
    }

    /**
     * Сохранить данные провайдера и правило расчёта. Возвращает `true`,
     * если запись создана.
     */
    private function store(VideoModelDescriptionData $description, VideoPriceRuleData $rule): bool
    {
        $stored = $this->query()
            ->where(column: 'model_code', operator: '=', value: $description->modelCode)
            ->first();

        $isNew = ! $stored instanceof VideoModel;
        $videoModel = $stored ?? new VideoModel;

        $videoModel->provider = ModelProvider::Fal;
        $videoModel->model_code = $description->modelCode;
        $videoModel->mode = $description->mode;
        $videoModel->provider_name = $description->name;
        $videoModel->provider_description = $description->description;
        $videoModel->provider_status = $description->isDeprecated
            ? ModelProviderStatus::Deprecated
            : ModelProviderStatus::Available;
        $videoModel->is_listed = true;
        $videoModel->price_rule = $rule;
        $videoModel->provider_billing_unit = $description->billingUnit;
        $videoModel->provider_unit_price = $description->unitPrice;
        $videoModel->source_file_field = $description->sourceFileField;
        $videoModel->parameters = new DataCollection(
            dataClass: VideoModelParameterData::class,
            items: $this->applyRuleValues(parameters: $description->parameters, rule: $rule),
        );
        $videoModel->synced_at = now();

        $videoModel->save();

        return $isNew;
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
     * @return Builder<VideoModel>
     */
    private function query(): Builder
    {
        return VideoModel::query()->where(column: 'provider', operator: '=', value: ModelProvider::Fal);
    }

    /**
     * Поставить синхронизацию каталога моделей видео в очередь. Работу выполняет воркер:
     * событие расписания на сетевой обход каталога своего процесса
     * не тратит.
     */
    public function dispatchJob(): void
    {
        self::dispatch();
    }

    /**
     * Очередь видео: всплеск соседнего домена её воркеров не занимает.
     * Повторных попыток нет: недоступный провайдер оставляет каталог
     * на прежних данных, и это исход синхронизации, а не сбой задачи.
     */
    public function configureJob(JobDecorator $job): void
    {
        $job->onQueue(QueueName::Video->value)->setTries(1)->setTimeout(self::JOB_TIMEOUT_SECONDS);
    }

    /**
     * Предмет задачи — само действие: параметров у неё нет, поэтому
     * в очереди живёт не больше одной синхронизации каталога моделей видео.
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
        return 'video-models:sync';
    }

    public function getCommandDescription(): string
    {
        return 'Синхронизировать каталог моделей видео с провайдером';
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

        return Command::SUCCESS;
    }
}
