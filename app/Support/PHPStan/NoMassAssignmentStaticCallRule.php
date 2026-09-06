<?php

declare(strict_types=1);

namespace App\Support\PHPStan;

use Illuminate\Database\Eloquent\Model;
use PhpParser\Node;
use PhpParser\Node\Expr\StaticCall;
use PHPStan\Analyser\Scope;
use PHPStan\Reflection\ReflectionProvider;
use PHPStan\Rules\IdentifierRuleError;
use PHPStan\Rules\Rule;
use PHPStan\Rules\RuleErrorBuilder;
use PHPStan\Type\ObjectType;

/**
 * Запрещает заполнять запись массивом атрибутов статическим вызовом на модели:
 * `User::create([...])`, `ChatModel::firstOrNew([...])`.
 *
 * @implements Rule<StaticCall>
 */
final class NoMassAssignmentStaticCallRule implements Rule
{
    public function __construct(private readonly ReflectionProvider $reflectionProvider) {}

    public function getNodeType(): string
    {
        return StaticCall::class;
    }

    /**
     * @return list<IdentifierRuleError>
     */
    public function processNode(Node $node, Scope $scope): array
    {
        if (! $node->name instanceof Node\Identifier || ! $node->class instanceof Node\Name) {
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

        $method = $node->name->toString();

        if (! in_array(needle: $method, haystack: MassAssignment::forbiddenMethodsFor(new ObjectType($className)), strict: true)) {
            return [];
        }

        return [
            RuleErrorBuilder::message(MassAssignment::methodMessage($method))
                ->identifier(MassAssignment::ERROR_IDENTIFIER)
                ->build(),
        ];
    }
}
