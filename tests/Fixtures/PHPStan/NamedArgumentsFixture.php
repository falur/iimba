<?php

declare(strict_types=1);

namespace Tests\Fixtures\PHPStan;

use DateTimeImmutable;
use DateTimeZone;

/**
 * Разбираемые правилом случаи. Файл не входит в анализируемые пути проекта
 * и существует только ради проверки самого правила.
 */
final class NamedArgumentsFixture
{
    public function forbiddenFunctionCall(string $text): bool
    {
        return str_contains($text, 'иимба');
    }

    public function forbiddenPartiallyNamedCall(string $text): string
    {
        return str_replace('а', replace: 'б', subject: $text);
    }

    public function forbiddenConstructorCall(): DateTimeImmutable
    {
        return new DateTimeImmutable('now', new DateTimeZone('Europe/Moscow'));
    }

    public function forbiddenMethodCall(string $text): string
    {
        return $this->repeat($text, 2);
    }

    public function forbiddenStaticCall(string $text): string
    {
        return self::wrap($text, '«', '»');
    }

    public function allowedSingleArgument(string $text): string
    {
        return mb_strtoupper($text);
    }

    public function allowedNamedArguments(string $text): bool
    {
        return str_contains(haystack: $text, needle: 'иимба');
    }

    public function allowedVariadicCall(string $text): string
    {
        return sprintf('%s: %s', 'иимба', $text);
    }

    public function allowedArgumentUnpacking(string $text): string
    {
        $arguments = ['text' => $text, 'times' => 2];

        return $this->repeat(...$arguments);
    }

    private function repeat(string $text, int $times): string
    {
        return str_repeat(string: $text, times: $times);
    }

    private static function wrap(string $text, string $prefix, string $suffix): string
    {
        return $prefix.$text.$suffix;
    }
}
