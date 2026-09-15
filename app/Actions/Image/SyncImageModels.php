<?php

declare(strict_types=1);

namespace App\Actions\Image;

use App\Data\Image\ImageModelParameterData;
use App\Data\Image\ImageModelSyncResultData;
use App\Data\Image\ImagePriceRuleData;
use App\Data\Provider\ImageModelDescriptionData;
use App\Enums\ImageParameter;
use App\Enums\ModelProvider;
use App\Enums\ModelProviderStatus;
use App\Enums\QueueName;
use App\Integrations\Contracts\MediaProvider;
use App\Models\ImageModel;
use App\Support\ImagePriceRules;
use Illuminate\Config\Repository as Config;
use Illuminate\Console\Command;
use Illuminate\Contracts\Queue\ShouldBeUnique;
use Illuminate\Database\Eloquent\Builder;
use Lorisleiva\Actions\Concerns\AsAction;
use Lorisleiva\Actions\Decorators\JobDecorator;
use Psr\Log\LoggerInterface;
use Spatie\LaravelData\DataCollection;

/**
 * Синхронизация каталога моделей изображений с провайдером. Обновляет данные
 * провайдера и переносит в каталог формулу количества единиц из настройки
 * приложения: свою формулу провайдер публикует только текстом. Активность,
 * наценку, название, описание и порядок задаёт администратор, и синхронизация
 * их не затрагивает. Недоступность провайдера оставляет каталог на последних
 * известных данных.
 *
 * Модель, которую приложение не умеет считать — без формулы, без цены
 * провайдера, с чужим режимом работы или без выводимого размера там, где он
 * нужен, — не импортируется: новой записи для неё не создаётся, а ранее
 * импортированная сохраняется ради истории и лишь помечается неподдерживаемой.
 */
final class SyncImageModels implements ShouldBeUnique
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
        private readonly ImagePriceRules $priceRules,
        private readonly Config $config,
        private readonly LoggerInterface $logger,
    ) {}

    public function handle(): ImageModelSyncResultData
    {
        $modelCodes = $this->listedModelCodes();
        $catalog = $this->mediaProvider->imageModelDescriptions($modelCodes);

        if (! $catalog->isAvailable) {
            return ImageModelSyncResultData::unavailable();
        }

        $unlisted = $this->unlistRemovedModels($modelCodes);
        $created = 0;
        $updated = 0;
        $unsupportedModelCodes = $catalog->unsupportedModelCodes;

        foreach ($catalog->descriptions as $description) {
            $rule = $this->priceRules->forModel($description->modelCode);

            if (! $rule instanceof ImagePriceRuleData || ! $this->isCalculable(description: $description, rule: $rule)) {
                $unsupportedModelCodes[] = $description->modelCode;

                continue;
            }

            $this->reportPriceDivergence(description: $description, rule: $rule);

            $this->store(description: $description, rule: $rule) ? $created++ : $updated++;
        }

        return ImageModelSyncResultData::completed(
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
            array: $this->config->array('fal.image_models'),
            callback: static fn (mixed $modelCode): bool => is_string($modelCode) && $modelCode !== '',
        ));
    }

    /**
     * Умеет ли приложение объявить цену такой модели до запуска. Размер
     * результата нужен формулам по площади, а выводится он из параметров.
     */
    private function isCalculable(ImageModelDescriptionData $description, ImagePriceRuleData $rule): bool
    {
        if (! $rule->formula->requiresImageSize()) {
            return true;
        }

        return ImagePriceRules::derivesImageSize($description->parameters);
    }

    /**
     * Расхождение пришедшего от провайдера с объявленным формулой. Модель
     * при этом не гасится и считается по цене провайдера: ночная смена цены
     * не должна убирать модель у пользователей, а перекос списаний поймает
     * суточная сверка.
     */
    private function reportPriceDivergence(ImageModelDescriptionData $description, ImagePriceRuleData $rule): void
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
     * @param  array<int, ImageModelParameterData>  $parameters
     * @return array<int, ImageModelParameterData>
     */
    private function applyRuleValues(array $parameters, ImagePriceRuleData $rule): array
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

            $applied[] = new ImageModelParameterData(name: $parameter->name, values: $allowed);
            $covered[] = $parameter->name->value;
        }

        foreach ($rule->values as $parameter => $allowed) {
            $name = ImageParameter::tryFrom($parameter);

            if ($name instanceof ImageParameter && ! in_array(needle: $parameter, haystack: $covered, strict: true)) {
                $applied[] = new ImageModelParameterData(name: $name, values: $allowed);
            }
        }

        return $applied;
    }

    /**
     * Сохранить данные провайдера и правило расчёта. Возвращает `true`,
     * если запись создана.
     */
    private function store(ImageModelDescriptionData $description, ImagePriceRuleData $rule): bool
    {
        $stored = $this->query()
            ->where(column: 'model_code', operator: '=', value: $description->modelCode)
            ->first();

        $isNew = ! $stored instanceof ImageModel;
        $imageModel = $stored ?? new ImageModel;

        $imageModel->provider = ModelProvider::Fal;
        $imageModel->model_code = $description->modelCode;
        $imageModel->mode = $description->mode;
        $imageModel->provider_name = $description->name;
        $imageModel->provider_description = $description->description;
        $imageModel->provider_status = $description->isDeprecated
            ? ModelProviderStatus::Deprecated
            : ModelProviderStatus::Available;
        $imageModel->is_listed = true;
        $imageModel->price_rule = $rule;
        $imageModel->provider_billing_unit = $description->billingUnit;
        $imageModel->provider_unit_price = $description->unitPrice;
        $imageModel->size_limits = $description->sizeLimits;
        $imageModel->source_image_field = $description->sourceImageField;
        $imageModel->max_images = $description->maxImages;
        $imageModel->parameters = new DataCollection(
            dataClass: ImageModelParameterData::class,
            items: $this->applyRuleValues(parameters: $description->parameters, rule: $rule),
        );
        $imageModel->synced_at = now();

        $imageModel->save();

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
     * @return Builder<ImageModel>
     */
    private function query(): Builder
    {
        return ImageModel::query()->where(column: 'provider', operator: '=', value: ModelProvider::Fal);
    }

    /**
     * Поставить синхронизацию каталога моделей изображений в очередь. Работу выполняет воркер:
     * событие расписания на сетевой обход каталога своего процесса
     * не тратит.
     */
    public function dispatchJob(): void
    {
        self::dispatch();
    }

    /**
     * Очередь изображений: всплеск соседнего домена её воркеров не занимает.
     * Повторных попыток нет: недоступный провайдер оставляет каталог
     * на прежних данных, и это исход синхронизации, а не сбой задачи.
     */
    public function configureJob(JobDecorator $job): void
    {
        $job->onQueue(QueueName::Images->value)->setTries(1)->setTimeout(self::JOB_TIMEOUT_SECONDS);
    }

    /**
     * Предмет задачи — само действие: параметров у неё нет, поэтому
     * в очереди живёт не больше одной синхронизации каталога моделей изображений.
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
        return 'image-models:sync';
    }

    public function getCommandDescription(): string
    {
        return 'Синхронизировать каталог моделей изображений с провайдером';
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
