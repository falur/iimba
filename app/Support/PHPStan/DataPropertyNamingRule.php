<?php

declare(strict_types=1);

namespace App\Support\PHPStan;

use PhpParser\Node;
use PHPStan\Analyser\Scope;
use PHPStan\Node\ClassPropertyNode;
use PHPStan\Rules\IdentifierRuleError;
use PHPStan\Rules\Rule;
use PHPStan\Rules\RuleErrorBuilder;
use Spatie\LaravelData\Contracts\BaseData;

/**
 * Требует именовать свойства Data-объектов в camelCase. Имя свойства DTO —
 * это имя поля контракта между слоями: одна форма на весь проект избавляет
 * от разнобоя `chat_model_id` и `chatModelId` в соседних объектах и от
 * перевода имён на границе.
 *
 * @implements Rule<ClassPropertyNode>
 */
final class DataPropertyNamingRule implements Rule
{
    /** Идентификатор ошибки: по нему её видно в выводе анализа. */
    public const string ERROR_IDENTIFIER = 'iimba.dataPropertyNaming';

    /**
     * camelCase: строчное начало, дальше слова с заглавной буквы. После заглавной
     * обязателен хотя бы один строчный знак или цифра, поэтому `providerId`
     * проходит, а `providerID` — нет.
     */
    private const string CAMEL_CASE = '/^[a-z][a-z0-9]*(?:[A-Z][a-z0-9]+)*$/';

    public function getNodeType(): string
    {
        return ClassPropertyNode::class;
    }

    /**
     * @return list<IdentifierRuleError>
     */
    public function processNode(Node $node, Scope $scope): array
    {
        if (! $node->getClassReflection()->is(BaseData::class)) {
            return [];
        }

        $name = $node->getName();

        if (preg_match(pattern: self::CAMEL_CASE, subject: $name) === 1) {
            return [];
        }

        return [
            RuleErrorBuilder::message(sprintf(
                'Свойство Data-объекта названо не в camelCase: $%s. Имя поля контракта между слоями пишется одной формой на весь проект.',
                $name,
            ))
                ->identifier(self::ERROR_IDENTIFIER)
                ->line($node->getStartLine())
                ->build(),
        ];
    }
}
