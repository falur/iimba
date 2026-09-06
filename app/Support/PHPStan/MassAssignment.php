<?php

declare(strict_types=1);

namespace App\Support\PHPStan;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\Relation;
use PHPStan\Analyser\Scope;
use PHPStan\Type\ObjectType;
use PHPStan\Type\Type;

/**
 * Общая часть правил, запрещающих заполнять запись массивом атрибутов.
 * Запись создаётся и меняется присваиванием свойств: ключи и значения массива
 * не проверяются ни типами, ни статическим анализом, поэтому опечатка в имени
 * поля и неверный тип значения обнаружились бы только во время работы.
 */
final class MassAssignment
{
    /** Идентификатор ошибки: по нему её видно в выводе анализа. */
    public const string ERROR_IDENTIFIER = 'iimba.modelMassAssignment';

    /** Методы модели: массивом они и создают запись, и меняют её. */
    private const array ON_MODEL = [
        'fill',
        'forceFill',
        'make',
        'create',
        'forceCreate',
        'update',
        'updateQuietly',
        'updateOrCreate',
        'firstOrCreate',
        'firstOrNew',
        'createOrFirst',
    ];

    /**
     * Методы построителя запроса: запрещено только создание записи.
     * Массовое обновление одним запросом остаётся разрешённым — перебор
     * записей по одной означал бы запросы в цикле.
     */
    private const array ON_BUILDER = [
        'make',
        'create',
        'forceCreate',
        'updateOrCreate',
        'firstOrCreate',
        'firstOrNew',
        'createOrFirst',
    ];

    /** Методы связи: то же, что у построителя, плюс создание сразу нескольких записей. */
    private const array ON_RELATION = [
        'make',
        'create',
        'forceCreate',
        'forceCreateMany',
        'createMany',
        'createManyQuietly',
        'updateOrCreate',
        'firstOrCreate',
        'firstOrNew',
        'createOrFirst',
    ];

    /**
     * Каталоги, которые правило не проверяет: применённую миграцию править
     * нельзя, а её содержимое — снимок состояния на момент выпуска.
     */
    private const array SKIPPED_DIRECTORIES = [
        '/database/migrations/',
        '/database/updates/',
    ];

    /**
     * Запрещённые методы для получателя вызова. Фабрики моделей сюда
     * не попадают: массив в их состояниях — устройство самого пакета.
     *
     * @return array<int, string>
     */
    public static function forbiddenMethodsFor(Type $calledOnType): array
    {
        if (self::isType(type: $calledOnType, className: Relation::class)) {
            return self::ON_RELATION;
        }

        if (self::isType(type: $calledOnType, className: Builder::class)) {
            return self::ON_BUILDER;
        }

        if (self::isType(type: $calledOnType, className: Model::class)) {
            return self::ON_MODEL;
        }

        return [];
    }

    /**
     * Проверяется ли этот файл правилом.
     */
    public static function checksFile(Scope $scope): bool
    {
        $file = str_replace(search: '\\', replace: '/', subject: $scope->getFile());

        foreach (self::SKIPPED_DIRECTORIES as $directory) {
            if (str_contains(haystack: $file, needle: $directory)) {
                return false;
            }
        }

        return true;
    }

    public static function methodMessage(string $method): string
    {
        return sprintf(
            'Запись заполняется массивом атрибутов в %s(). Создавай и меняй её присваиванием свойств: $model->field = $value; $model->save().',
            $method,
        );
    }

    public static function constructorMessage(string $className): string
    {
        return sprintf(
            'Атрибуты переданы в конструктор %s. Создавай запись без аргументов и присваивай свойства: $model = new %s; $model->field = $value; $model->save().',
            $className,
            class_basename($className),
        );
    }

    /**
     * @param  class-string  $className
     */
    private static function isType(Type $type, string $className): bool
    {
        return (new ObjectType($className))->isSuperTypeOf($type)->yes();
    }
}
