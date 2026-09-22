<?php

declare(strict_types=1);

namespace App\Support;

use App\Data\Audio\AudioFixedFieldData;
use App\Data\Audio\AudioPreparationRuleData;
use App\Data\Audio\AudioPriceRuleData;
use App\Enums\AudioKind;
use App\Enums\AudioOperation;
use App\Enums\AudioPriceFormula;
use App\Enums\AudioSourceFileKind;
use App\Enums\MediaParameterForm;
use Illuminate\Config\Repository as Config;

/**
 * Перечень аудио-моделей приложения: вид записи, операция над готовой
 * записью, вид принимаемого исходного файла, формула количества единиц,
 * ожидаемые единица и цена провайдера, подготовительная ступень
 * двухступенчатой модели, значения полей, уходящие провайдеру всегда,
 * и заданные владельцем голоса.
 *
 * Вид здесь потому, что категория провайдера озвучку, музыку и эффекты
 * не различает, а формула — потому, что провайдер публикует её только текстом
 * на странице модели. Долларов сами формулы не содержат: ожидаемая цена нужна
 * одной лишь сверке.
 */
final class AudioPriceRules
{
    public function __construct(
        private readonly Config $config,
        private readonly UsdPrice $usdPrice,
    ) {}

    /**
     * Коды эндпоинтов перечня приложения.
     *
     * @return array<int, string>
     */
    public function listedModelCodes(): array
    {
        return array_values(array_filter(
            array: array_keys($this->config->array('fal.audio_models')),
            callback: static fn (mixed $modelCode): bool => is_string($modelCode) && $modelCode !== '',
        ));
    }

    /**
     * Коды подготовительных эндпоинтов перечня. Своих записей каталога
     * они не заводят, но их цену синхронизация обязана снять у провайдера
     * вместе с остальными: без неё цену двухступенчатой модели объявить
     * нечем.
     *
     * @return array<int, string>
     */
    public function preparationModelCodes(): array
    {
        $codes = [];

        foreach ($this->listedModelCodes() as $modelCode) {
            $preparation = $this->preparationOf($modelCode);

            if ($preparation instanceof AudioPreparationRuleData) {
                $codes[] = $preparation->modelCode;
            }
        }

        return array_values(array_unique($codes));
    }

    /**
     * Вид модели или `null`, если перечень его не объявил: такую модель
     * приложение показать не сумеет и в каталог не импортирует.
     */
    public function kindOf(string $modelCode): ?AudioKind
    {
        $kind = $this->entry($modelCode)['kind'] ?? null;

        return is_string($kind) ? AudioKind::tryFrom($kind) : null;
    }

    /**
     * Операция модели внутри вида изменения аудио или `null`, если вид
     * её не выбирает.
     */
    public function operationOf(string $modelCode): ?AudioOperation
    {
        $operation = $this->entry($modelCode)['operation'] ?? null;

        return is_string($operation) ? AudioOperation::tryFrom($operation) : null;
    }

    /**
     * Что модель принимает исходным файлом: запись или ролик. `null` —
     * готового файла модель не принимает вовсе.
     */
    public function sourceFileKindOf(string $modelCode): ?AudioSourceFileKind
    {
        $sourceFile = $this->entry($modelCode)['source_file'] ?? null;

        return is_string($sourceFile) ? AudioSourceFileKind::tryFrom($sourceFile) : null;
    }

    /**
     * Требует ли модель текста. Перечень объявляет это там, где поле
     * подсказки у модели имеет своё значение по умолчанию: запрос без текста
     * вернул бы звук из примера провайдера, а не по тому, что прислал
     * пользователь.
     */
    public function isPromptRequiredOf(string $modelCode): bool
    {
        return ($this->entry($modelCode)['prompt_required'] ?? null) === true;
    }

    /**
     * Предел длительности исходного файла в секундах, объявленный перечнем.
     * Он нужен там, где предел назван страницей модели, а не её схемой.
     */
    public function sourceSecondsMaxOf(string $modelCode): ?int
    {
        $seconds = $this->entry($modelCode)['source_seconds_max'] ?? null;

        return is_int($seconds) && $seconds >= 1 ? $seconds : null;
    }

    /**
     * Подготовительная ступень модели или `null`, если обращение к провайдеру
     * у неё одно. Ступень без формулы цены равносильна её отсутствию:
     * объявить цену такой модели нечем, и синхронизация её не импортирует.
     */
    public function preparationOf(string $modelCode): ?AudioPreparationRuleData
    {
        $preparation = $this->entry($modelCode)['preparation'] ?? null;

        if (! is_array($preparation)) {
            return null;
        }

        $preparationModelCode = $preparation['model_code'] ?? null;
        $rule = $this->ruleOf($preparation);

        if (! is_string($preparationModelCode) || $preparationModelCode === '' || ! $rule instanceof AudioPriceRuleData) {
            return null;
        }

        return new AudioPreparationRuleData(modelCode: $preparationModelCode, priceRule: $rule);
    }

    /**
     * Формула модели или `null`, если её нет: цену такой генерации нельзя
     * объявить до запуска.
     */
    public function forModel(string $modelCode): ?AudioPriceRuleData
    {
        return $this->ruleOf($this->entry($modelCode));
    }

    /**
     * Формула количества единиц, объявленная записью перечня или её
     * подготовительной ступенью.
     *
     * @param  array<array-key, mixed>  $entry
     */
    private function ruleOf(array $entry): ?AudioPriceRuleData
    {
        $formula = is_string($entry['formula'] ?? null) ? AudioPriceFormula::tryFrom($entry['formula']) : null;
        $expectedUnit = is_string($entry['expected_unit'] ?? null) ? trim($entry['expected_unit']) : '';
        $expectedUnitPrice = $this->price($entry['expected_price'] ?? null);

        if (! $formula instanceof AudioPriceFormula || $expectedUnit === '' || $expectedUnitPrice === null) {
            return null;
        }

        return new AudioPriceRuleData(
            formula: $formula,
            expectedUnit: $expectedUnit,
            expectedUnitPrice: $expectedUnitPrice,
        );
    }

    /**
     * Значения полей, которые уходят провайдеру всегда. Без них запрос
     * не выполнится или выполнится дороже объявленного: формат результата,
     * число результатов за запуск и состав дорожек разделения задаёт
     * приложение, а имена этих полей у моделей разные.
     *
     * Значение бывает списком: перечень дорожек провайдер принимает массивом,
     * и форма значения едет вместе с ним — посланное не в той форме провайдер
     * отклоняет.
     *
     * @return array<int, AudioFixedFieldData>
     */
    public function fixedFieldsOf(string $modelCode): array
    {
        $fixed = $this->entry($modelCode)['fixed'] ?? null;

        if (! is_array($fixed)) {
            return [];
        }

        $fields = [];

        foreach ($fixed as $field => $value) {
            if (! is_string($field) || $field === '') {
                continue;
            }

            if (is_string($value) && $value !== '') {
                $fields[] = new AudioFixedFieldData(name: $field, value: $value, form: MediaParameterForm::Auto);

                continue;
            }

            $items = is_array($value) ? $this->stringList($value) : [];

            if ($items !== []) {
                $fields[] = new AudioFixedFieldData(
                    name: $field,
                    value: implode(separator: ',', array: $items),
                    form: MediaParameterForm::ListOfText,
                );
            }
        }

        return $fields;
    }

    /**
     * Голоса, заданные владельцем поверх объявленных схемой модели. Пустой
     * перечень означает, что голоса берутся из схемы.
     *
     * @return array<int, string>
     */
    public function voicesOf(string $modelCode): array
    {
        $voices = $this->entry($modelCode)['voices'] ?? null;

        return is_array($voices) ? $this->stringList($voices) : [];
    }

    /**
     * Непустые строки перечня в порядке объявления.
     *
     * @param  array<array-key, mixed>  $values
     * @return array<int, string>
     */
    private function stringList(array $values): array
    {
        return array_values(array_filter(
            array: $values,
            callback: static fn (mixed $value): bool => is_string($value) && $value !== '',
        ));
    }

    /**
     * Запись перечня по коду модели.
     *
     * @return array<array-key, mixed>
     */
    private function entry(string $modelCode): array
    {
        $entry = $this->config->array('fal.audio_models')[$modelCode] ?? null;

        return is_array($entry) ? $entry : [];
    }

    /**
     * Цена в тысячных долях копейки из цены в долларах.
     */
    private function price(mixed $usd): ?int
    {
        if (is_int($usd) || is_float($usd)) {
            $usd = (string) $usd;
        }

        return is_string($usd) ? $this->usdPrice->toThousandthsOfKopeck($usd) : null;
    }
}
