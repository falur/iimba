<?php

declare(strict_types=1);

namespace App\Support\PHPStan;

use Illuminate\Database\Eloquent\Model;
use PhpParser\Node;
use PhpParser\Node\Expr\MethodCall;
use PHPStan\Analyser\Scope;
use PHPStan\Rules\IdentifierRuleError;
use PHPStan\Rules\Rule;
use PHPStan\Rules\RuleErrorBuilder;
use PHPStan\Type\ObjectType;

/**
 * Запрещает переписывать атрибуты записи пачкой: `$model->setRawAttributes([...])`
 * подменяет все поля разом в обход присваивания свойств и оставляет объект
 * рассинхронизированным с исходными значениями, поэтому дальше непонятно,
 * какие поля считаются изменёнными. Свежее состояние берётся возвратом
 * заблокированной записи из транзакции.
 *
 * @implements Rule<MethodCall>
 */
final class NoSetRawAttributesRule implements Rule
{
    /** Идентификатор ошибки: по нему её видно в выводе анализа. */
    public const string ERROR_IDENTIFIER = 'iimba.setRawAttributes';

    private const string FORBIDDEN_METHOD = 'setRawAttributes';

    public function getNodeType(): string
    {
        return MethodCall::class;
    }

    /**
     * @return list<IdentifierRuleError>
     */
    public function processNode(Node $node, Scope $scope): array
    {
        if (! $node->name instanceof Node\Identifier) {
            return [];
        }

        if ($node->name->toString() !== self::FORBIDDEN_METHOD) {
            return [];
        }

        if (! (new ObjectType(Model::class))->isSuperTypeOf($scope->getType($node->var))->yes()) {
            return [];
        }

        return [
            RuleErrorBuilder::message(
                'Атрибуты записи переписаны пачкой в setRawAttributes(). Свежее состояние возвращай из транзакции заблокированной записью, а поля меняй присваиванием свойств.'
            )
                ->identifier(self::ERROR_IDENTIFIER)
                ->build(),
        ];
    }
}
