<?php

declare(strict_types=1);

namespace App\Support\PHPStan;

use PhpParser\Node;
use PhpParser\Node\Expr\MethodCall;
use PHPStan\Analyser\Scope;
use PHPStan\Rules\IdentifierRuleError;
use PHPStan\Rules\Rule;
use PHPStan\Rules\RuleErrorBuilder;

/**
 * Запрещает заполнять запись массивом атрибутов через вызов на объекте:
 * `$model->fill([...])`, `$model->update([...])`, `$chat->messages()->create([...])`,
 * `Model::query()->firstOrNew([...])`. Массовое обновление одним запросом
 * — `Model::query()->where(...)->update([...])` — остаётся разрешённым.
 *
 * @implements Rule<MethodCall>
 */
final class NoMassAssignmentMethodCallRule implements Rule
{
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

        if (! MassAssignment::checksFile($scope)) {
            return [];
        }

        $method = $node->name->toString();

        if (! in_array(needle: $method, haystack: MassAssignment::forbiddenMethodsFor($scope->getType($node->var)), strict: true)) {
            return [];
        }

        return [
            RuleErrorBuilder::message(MassAssignment::methodMessage($method))
                ->identifier(MassAssignment::ERROR_IDENTIFIER)
                ->build(),
        ];
    }
}
