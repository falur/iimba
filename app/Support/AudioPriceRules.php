<?php

declare(strict_types=1);

namespace App\Support;

use App\Data\Audio\AudioPriceRuleData;
use App\Enums\AudioKind;
use App\Enums\AudioPriceFormula;
use Illuminate\Config\Repository as Config;

/**
 * Перечень аудио-моделей приложения: вид записи, формула количества единиц,
 * ожидаемые единица и цена провайдера, значения полей, уходящие провайдеру
 * всегда, и заданные владельцем голоса.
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
     * Вид модели или `null`, если перечень его не объявил: такую модель
     * приложение показать не сумеет и в каталог не импортирует.
     */
    public function kindOf(string $modelCode): ?AudioKind
    {
        $kind = $this->entry($modelCode)['kind'] ?? null;

        return is_string($kind) ? AudioKind::tryFrom($kind) : null;
    }

    /**
     * Формула модели или `null`, если её нет: цену такой генерации нельзя
     * объявить до запуска.
     */
    public function forModel(string $modelCode): ?AudioPriceRuleData
    {
        $rule = $this->entry($modelCode);

        $formula = is_string($rule['formula'] ?? null) ? AudioPriceFormula::tryFrom($rule['formula']) : null;
        $expectedUnit = is_string($rule['expected_unit'] ?? null) ? trim($rule['expected_unit']) : '';
        $expectedUnitPrice = $this->price($rule['expected_price'] ?? null);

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
     * не выполнится или выполнится дороже объявленного: формат результата
     * и число результатов за запуск задаёт приложение, а имена этих полей
     * у моделей разные.
     *
     * @return array<string, string>
     */
    public function fixedFieldsOf(string $modelCode): array
    {
        $fixed = $this->entry($modelCode)['fixed'] ?? null;

        if (! is_array($fixed)) {
            return [];
        }

        $fields = [];

        foreach ($fixed as $field => $value) {
            if (is_string($field) && $field !== '' && is_string($value) && $value !== '') {
                $fields[$field] = $value;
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

        if (! is_array($voices)) {
            return [];
        }

        return array_values(array_filter(
            array: $voices,
            callback: static fn (mixed $voice): bool => is_string($voice) && $voice !== '',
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
