<?php

declare(strict_types=1);

namespace App\Support\PHPStan;

use Illuminate\Console\Scheduling\Schedule;
use Illuminate\Support\Facades\Schedule as ScheduleFacade;
use PhpParser\Node;
use PhpParser\Node\Expr\CallLike;
use PhpParser\Node\Expr\ClassConstFetch;
use PhpParser\Node\Expr\MethodCall;
use PhpParser\Node\Expr\StaticCall;
use PHPStan\Analyser\Scope;
use PHPStan\Rules\IdentifierRuleError;
use PHPStan\Rules\Rule;
use PHPStan\Rules\RuleErrorBuilder;
use PHPStan\Type\ObjectType;

/**
 * Запрещает задавать команду расписания строковой сигнатурой:
 * `Schedule::command('chat-models:sync')`. Первым аргументом передаётся
 * имя класса Action — `Schedule::command(SyncChatModels::class)`, —
 * тогда переименование команды не оставляет в расписании мёртвой строки.
 *
 * @implements Rule<CallLike>
 */
final class ScheduleCommandClassRule implements Rule
{
    /** Идентификатор ошибки: по нему её видно в выводе анализа. */
    public const string ERROR_IDENTIFIER = 'iimba.scheduleCommandClass';

    public function getNodeType(): string
    {
        return CallLike::class;
    }

    /**
     * @return list<IdentifierRuleError>
     */
    public function processNode(Node $node, Scope $scope): array
    {
        if (! $this->isScheduleCommandCall(node: $node, scope: $scope)) {
            return [];
        }

        $arguments = $node->getArgs();

        if ($arguments === []) {
            return [];
        }

        if ($arguments[0]->value instanceof ClassConstFetch) {
            return [];
        }

        return [
            RuleErrorBuilder::message(
                'Команда расписания задана не классом. Передавай первым аргументом имя класса Action: Schedule::command(SyncChatModels::class).',
            )
                ->identifier(self::ERROR_IDENTIFIER)
                ->build(),
        ];
    }

    private function isScheduleCommandCall(Node $node, Scope $scope): bool
    {
        if ($node instanceof StaticCall) {
            return $node->name instanceof Node\Identifier
                && $node->name->toString() === 'command'
                && $node->class instanceof Node\Name
                && $scope->resolveName($node->class) === ScheduleFacade::class;
        }

        if ($node instanceof MethodCall) {
            return $node->name instanceof Node\Identifier
                && $node->name->toString() === 'command'
                && (new ObjectType(Schedule::class))->isSuperTypeOf($scope->getType($node->var))->yes();
        }

        return false;
    }
}
