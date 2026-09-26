<?php

declare(strict_types=1);

namespace App\Support;

use App\Data\System\QueueJobTimingData;
use Illuminate\Contracts\Foundation\Application;
use Illuminate\Contracts\Queue\ShouldBeUnique;
use ReflectionClass;
use Symfony\Component\Finder\Finder;

/**
 * Перечень задач очереди, собранный по каталогу действий. Перечень, набранный
 * руками, следующую добавленную задачу пропускает молча, а проверка настроек
 * при этом продолжает утверждать, что расхождений нет, — поэтому задачи
 * ищутся самим кодом: задача очереди — это действие с точкой входа `asJob()`,
 * а её сроки объявлены константами рядом с ней.
 *
 * Необъявленная константа не подменяется умолчанием: такая задача возвращается
 * с пустым сроком, и проверка называет её непроверяемой.
 */
final class QueueJobTimings
{
    /** Каталог действий относительно корня приложения: точки входа очереди живут только в нём. */
    private const string ACTIONS_DIRECTORY = 'Actions';

    /** Пространство имён того же каталога. */
    private const string ACTIONS_NAMESPACE = 'App\\Actions\\';

    /** Точка входа очереди: по ней действие и опознаётся как задача. */
    public const string JOB_ENTRY_POINT = 'asJob';

    /** Константа срока самой задачи. */
    public const string TIMEOUT_CONSTANT = 'JOB_TIMEOUT_SECONDS';

    /** Константа срока блокировки уникальности. */
    public const string UNIQUE_FOR_CONSTANT = 'JOB_UNIQUE_FOR_SECONDS';

    public function __construct(private readonly Application $application) {}

    /**
     * Все задачи очереди приложения, в порядке имён их классов.
     *
     * @return array<int, QueueJobTimingData>
     */
    public function all(): array
    {
        $timings = [];

        foreach ($this->actionClasses() as $actionClass) {
            $reflection = new ReflectionClass($actionClass);

            if (! $reflection->hasMethod(self::JOB_ENTRY_POINT)) {
                continue;
            }

            $timings[] = new QueueJobTimingData(
                actionClass: $actionClass,
                timeoutSeconds: $this->secondsOf(reflection: $reflection, constant: self::TIMEOUT_CONSTANT),
                isUnique: $reflection->implementsInterface(ShouldBeUnique::class),
                uniqueForSeconds: $this->secondsOf(reflection: $reflection, constant: self::UNIQUE_FOR_CONSTANT),
            );
        }

        usort(
            array: $timings,
            callback: static fn (QueueJobTimingData $first, QueueJobTimingData $second): int => strcmp(string1: $first->actionClass, string2: $second->actionClass),
        );

        return $timings;
    }

    /**
     * Классы каталога действий. Имя класса строится по пути файла: каталог
     * отображён на пространство имён один к одному.
     *
     * @return array<int, class-string>
     */
    private function actionClasses(): array
    {
        $classes = [];

        $files = Finder::create()
            ->files()
            ->in($this->application->path(self::ACTIONS_DIRECTORY))
            ->name('*.php');

        foreach ($files as $file) {
            $relative = substr(string: $file->getRelativePathname(), offset: 0, length: -strlen('.php'));
            $class = self::ACTIONS_NAMESPACE.str_replace(search: '/', replace: '\\', subject: $relative);

            if (class_exists($class)) {
                $classes[] = $class;
            }
        }

        return $classes;
    }

    /**
     * Срок, объявленный константой класса. `null` — константы нет или она
     * не число: подставлять вместо неё что бы то ни было нельзя.
     *
     * @param  ReflectionClass<object>  $reflection
     */
    private function secondsOf(ReflectionClass $reflection, string $constant): ?int
    {
        if (! $reflection->hasConstant($constant)) {
            return null;
        }

        $seconds = $reflection->getConstant($constant);

        return is_int($seconds) ? $seconds : null;
    }
}
