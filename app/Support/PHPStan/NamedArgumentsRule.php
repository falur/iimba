<?php

declare(strict_types=1);

namespace App\Support\PHPStan;

use PhpParser\Node;
use PhpParser\Node\Expr\CallLike;
use PhpParser\Node\Expr\FuncCall;
use PhpParser\Node\Expr\MethodCall;
use PhpParser\Node\Expr\New_;
use PhpParser\Node\Expr\NullsafeMethodCall;
use PhpParser\Node\Expr\StaticCall;
use PHPStan\Analyser\Scope;
use PHPStan\Reflection\ParameterReflection;
use PHPStan\Reflection\ParametersAcceptor;
use PHPStan\Reflection\ParametersAcceptorSelector;
use PHPStan\Reflection\ReflectionProvider;
use PHPStan\Rules\IdentifierRuleError;
use PHPStan\Rules\Rule;
use PHPStan\Rules\RuleErrorBuilder;
use PHPStan\Type\ObjectType;
use PHPStan\Type\Type;

/**
 * Требует именовать все аргументы вызова, когда их больше одного.
 * Позиционный список из нескольких значений не говорит на месте вызова,
 * что каждое из них означает, и переставленные местами значения одного
 * типа проходят и анализ, и типизацию.
 *
 * @implements Rule<CallLike>
 */
final class NamedArgumentsRule implements Rule
{
    /** Идентификатор ошибки: по нему её видно в выводе анализа. */
    public const string ERROR_IDENTIFIER = 'iimba.namedArguments';

    /** С какого числа аргументов имена обязательны. */
    private const int MINIMUM_ARGUMENTS = 2;

    /**
     * Каталоги, которые правило не проверяет: применённую миграцию править
     * нельзя, а её содержимое — снимок состояния на момент выпуска.
     */
    private const array SKIPPED_DIRECTORIES = [
        '/database/migrations/',
        '/database/updates/',
    ];

    public function __construct(private readonly ReflectionProvider $reflectionProvider) {}

    public function getNodeType(): string
    {
        return CallLike::class;
    }

    /**
     * @return list<IdentifierRuleError>
     */
    public function processNode(Node $node, Scope $scope): array
    {
        if ($node->isFirstClassCallable()) {
            return [];
        }

        $arguments = $node->getArgs();

        if (count($arguments) < self::MINIMUM_ARGUMENTS) {
            return [];
        }

        if (! $this->checksFile($scope)) {
            return [];
        }

        foreach ($arguments as $argument) {
            if ($argument->unpack) {
                return [];
            }
        }

        $parameters = $this->parametersOf(node: $node, scope: $scope);

        if ($parameters === null) {
            return [];
        }

        foreach ($parameters as $parameter) {
            if ($parameter->isVariadic()) {
                return [];
            }
        }

        $positional = [];

        foreach ($arguments as $position => $argument) {
            if ($argument->name === null) {
                $positional[] = $parameters[$position]->getName();
            }
        }

        if ($positional === []) {
            return [];
        }

        return [
            RuleErrorBuilder::message($this->message($positional))
                ->identifier(self::ERROR_IDENTIFIER)
                ->build(),
        ];
    }

    /**
     * Параметры вызываемой функции или метода; `null`, если сигнатура неизвестна
     * и требовать имена нельзя.
     *
     * @return array<int, ParameterReflection>|null
     */
    private function parametersOf(CallLike $node, Scope $scope): ?array
    {
        if ($node instanceof FuncCall) {
            if (! $node->name instanceof Node\Name || ! $this->reflectionProvider->hasFunction(nameNode: $node->name, namespaceAnswerer: $scope)) {
                return null;
            }

            return $this->selectParameters(
                variants: $this->reflectionProvider->getFunction(nameNode: $node->name, namespaceAnswerer: $scope)->getVariants(),
                node: $node,
                scope: $scope,
            );
        }

        if ($node instanceof MethodCall || $node instanceof NullsafeMethodCall) {
            return $this->methodParameters(calledOnType: $scope->getType($node->var), node: $node, scope: $scope);
        }

        if ($node instanceof StaticCall) {
            return $this->methodParameters(calledOnType: $this->calledClassType(class: $node->class, scope: $scope), node: $node, scope: $scope);
        }

        if ($node instanceof New_) {
            return $this->constructorParameters(node: $node, scope: $scope);
        }

        return null;
    }

    /**
     * @return array<int, ParameterReflection>|null
     */
    private function methodParameters(?Type $calledOnType, MethodCall|NullsafeMethodCall|StaticCall $node, Scope $scope): ?array
    {
        if ($calledOnType === null || ! $node->name instanceof Node\Identifier) {
            return null;
        }

        $method = $node->name->toString();

        if (! $calledOnType->hasMethod($method)->yes()) {
            return null;
        }

        return $this->selectParameters(variants: $calledOnType->getMethod(methodName: $method, scope: $scope)->getVariants(), node: $node, scope: $scope);
    }

    /**
     * @return array<int, ParameterReflection>|null
     */
    private function constructorParameters(New_ $node, Scope $scope): ?array
    {
        if (! $node->class instanceof Node\Name) {
            return null;
        }

        $className = $scope->resolveName($node->class);

        if (! $this->reflectionProvider->hasClass($className)) {
            return null;
        }

        $classReflection = $this->reflectionProvider->getClass($className);

        if (! $classReflection->hasConstructor()) {
            return null;
        }

        return $this->selectParameters(variants: $classReflection->getConstructor()->getVariants(), node: $node, scope: $scope);
    }

    private function calledClassType(Node $class, Scope $scope): ?Type
    {
        if ($class instanceof Node\Name) {
            $className = $scope->resolveName($class);

            return $this->reflectionProvider->hasClass($className) ? new ObjectType($className) : null;
        }

        return $class instanceof Node\Expr ? $scope->getType($class) : null;
    }

    /**
     * @param  array<int, ParametersAcceptor>  $variants
     * @return array<int, ParameterReflection>|null
     */
    private function selectParameters(array $variants, CallLike $node, Scope $scope): ?array
    {
        if ($variants === []) {
            return null;
        }

        $parameters = ParametersAcceptorSelector::selectFromArgs(scope: $scope, args: $node->getArgs(), parametersAcceptors: $variants)->getParameters();

        return count($parameters) < count($node->getArgs()) ? null : $parameters;
    }

    /**
     * Проверяется ли этот файл правилом.
     */
    private function checksFile(Scope $scope): bool
    {
        $file = str_replace(search: '\\', replace: '/', subject: $scope->getFile());

        foreach (self::SKIPPED_DIRECTORIES as $directory) {
            if (str_contains(haystack: $file, needle: $directory)) {
                return false;
            }
        }

        return true;
    }

    /**
     * @param  array<int, string>  $positional
     */
    private function message(array $positional): string
    {
        return sprintf(
            'Вызов с несколькими аргументами передан позиционно. Именуй все аргументы: %s.',
            implode(separator: ', ', array: array_map(static fn (string $name): string => $name.':', $positional)),
        );
    }
}
