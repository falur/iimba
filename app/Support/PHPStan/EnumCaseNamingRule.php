<?php

declare(strict_types=1);

namespace App\Support\PHPStan;

use PhpParser\Node;
use PhpParser\Node\Scalar\String_;
use PhpParser\Node\Stmt\EnumCase;
use PHPStan\Analyser\Scope;
use PHPStan\Rules\IdentifierRuleError;
use PHPStan\Rules\Rule;
use PHPStan\Rules\RuleErrorBuilder;

/**
 * Требует одной формы имён перечисления: ключ в PascalCase, строковое
 * значение в snake_case. Ключ читается кодом, значение уходит в базу
 * и во внешние контракты, поэтому смешивать формы нельзя: `viewAny`
 * рядом с `top_up` заставляет помнить, у какого перечня какая запись.
 * Точка разделяет составное имя — `chat_models.view_any`, — и каждый
 * её сегмент тоже пишется в snake_case.
 *
 * @implements Rule<EnumCase>
 */
final class EnumCaseNamingRule implements Rule
{
    /** Идентификатор ошибки: по нему её видно в выводе анализа. */
    public const string ERROR_IDENTIFIER = 'iimba.enumCaseNaming';

    /**
     * PascalCase: каждое слово с заглавной буквы. После заглавной обязателен
     * хотя бы один строчный знак или цифра, поэтому `HoldRelease` проходит,
     * а `HTTPTimeout` — нет.
     */
    private const string PASCAL_CASE = '/^[A-Z][a-z0-9]*(?:[A-Z][a-z0-9]+)*$/';

    /** Один сегмент snake_case: строчные слова через подчёркивание. */
    private const string SNAKE_CASE_SEGMENT = '[a-z][a-z0-9]*(?:_[a-z0-9]+)*';

    public function getNodeType(): string
    {
        return EnumCase::class;
    }

    /**
     * @return list<IdentifierRuleError>
     */
    public function processNode(Node $node, Scope $scope): array
    {
        $errors = [];

        $name = $node->name->toString();

        if (preg_match(pattern: self::PASCAL_CASE, subject: $name) !== 1) {
            $errors[] = RuleErrorBuilder::message(sprintf(
                'Ключ перечисления назван не в PascalCase: %s. Ключи всех перечислений проекта пишутся одной формой.',
                $name,
            ))
                ->identifier(self::ERROR_IDENTIFIER)
                ->line($node->getStartLine())
                ->build();
        }

        $value = $node->expr;

        if ($value instanceof String_ && preg_match(pattern: $this->snakeCasePattern(), subject: $value->value) !== 1) {
            $errors[] = RuleErrorBuilder::message(sprintf(
                'Значение перечисления записано не в snake_case: %s. Значение уходит в базу и во внешние контракты, поэтому пишется строчными словами через подчёркивание; точка разделяет составное имя.',
                $value->value,
            ))
                ->identifier(self::ERROR_IDENTIFIER)
                ->line($node->getStartLine())
                ->build();
        }

        return $errors;
    }

    /**
     * snake_case целиком: один сегмент или несколько, разделённых точкой.
     */
    private function snakeCasePattern(): string
    {
        return sprintf('/^%s(?:\.%s)*$/', self::SNAKE_CASE_SEGMENT, self::SNAKE_CASE_SEGMENT);
    }
}
