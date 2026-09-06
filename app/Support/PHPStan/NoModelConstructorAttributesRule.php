<?php

declare(strict_types=1);

namespace App\Support\PHPStan;

use Illuminate\Database\Eloquent\Model;
use PhpParser\Node;
use PhpParser\Node\Expr\New_;
use PHPStan\Analyser\Scope;
use PHPStan\Reflection\ReflectionProvider;
use PHPStan\Rules\IdentifierRuleError;
use PHPStan\Rules\Rule;
use PHPStan\Rules\RuleErrorBuilder;

/**
 * Запрещает передавать атрибуты в конструктор модели: `new ChatMessage([...])`.
 * Запись создаётся без аргументов, а поля заполняются присваиванием.
 *
 * @implements Rule<New_>
 */
final class NoModelConstructorAttributesRule implements Rule
{
    public function __construct(private readonly ReflectionProvider $reflectionProvider) {}

    public function getNodeType(): string
    {
        return New_::class;
    }

    /**
     * @return list<IdentifierRuleError>
     */
    public function processNode(Node $node, Scope $scope): array
    {
        if ($node->getArgs() === [] || ! $node->class instanceof Node\Name) {
            return [];
        }

        if (! MassAssignment::checksFile($scope)) {
            return [];
        }

        $className = $scope->resolveName($node->class);

        if (! $this->reflectionProvider->hasClass($className)) {
            return [];
        }

        if (! $this->reflectionProvider->getClass($className)->is(Model::class)) {
            return [];
        }

        return [
            RuleErrorBuilder::message(MassAssignment::constructorMessage($className))
                ->identifier(MassAssignment::ERROR_IDENTIFIER)
                ->build(),
        ];
    }
}
