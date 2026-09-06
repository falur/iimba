<?php

declare(strict_types=1);

const NAMED_ARGUMENTS_FIXTURE = 'NamedArgumentsFixture.php';

test('правило требует именовать аргументы, когда их больше одного', function (): void {
    $reported = analysePHPStanFixture(NAMED_ARGUMENTS_FIXTURE, 'iimba.namedArguments');

    $forbidden = [
        'функция' => 'return str_contains($text,',
        'частично именованный вызов' => "return str_replace('а', replace:",
        'конструктор' => "return new DateTimeImmutable('now',",
        'метод объекта' => 'return $this->repeat($text,',
        'статический метод' => 'return self::wrap($text,',
    ];

    $expected = array_map(
        static fn (string $code): int => phpstanFixtureLineOf(NAMED_ARGUMENTS_FIXTURE, $code),
        array_values($forbidden),
    );

    sort($expected);
    sort($reported);

    expect($reported)->toBe($expected);
})->group('static-analysis');

test('правило не трогает одиночный аргумент, именованный вызов, вариативность и распаковку', function (): void {
    $reported = analysePHPStanFixture(NAMED_ARGUMENTS_FIXTURE, 'iimba.namedArguments');

    $allowed = [
        'один аргумент' => 'return mb_strtoupper($text);',
        'все аргументы именованы' => 'return str_contains(haystack:',
        'вариативный параметр' => "return sprintf('%s: %s',",
        'распаковка аргументов' => 'return $this->repeat(...$arguments);',
    ];

    $allowedLines = array_map(
        static fn (string $code): int => phpstanFixtureLineOf(NAMED_ARGUMENTS_FIXTURE, $code),
        array_values($allowed),
    );

    expect(array_intersect($reported, $allowedLines))->toBeEmpty();
})->group('static-analysis');
