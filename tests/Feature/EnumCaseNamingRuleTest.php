<?php

declare(strict_types=1);

const ENUM_CASE_NAMING_FIXTURE = 'EnumCaseNamingFixture.php';

test('правило требует PascalCase у ключей и snake_case у строковых значений', function (): void {
    $reported = analysePHPStanFixture(ENUM_CASE_NAMING_FIXTURE, 'iimba.enumCaseNaming');

    $forbidden = [
        'ключ в snake_case' => 'case top_up =',
        'ключ с аббревиатурой подряд заглавными' => 'case HTTPTimeout =',
        'значение с сегментом в camelCase' => 'case UsersViewAny =',
        'значение через дефис' => 'case Dashed =',
        'значение заглавными' => 'case Shouted =',
    ];

    $expected = array_map(
        static fn (string $code): int => phpstanFixtureLineOf(ENUM_CASE_NAMING_FIXTURE, $code),
        array_values($forbidden),
    );

    sort($expected);
    sort($reported);

    expect($reported)->toBe($expected);
})->group('static-analysis');

test('правило не трогает ключ в PascalCase со значением в snake_case', function (): void {
    $reported = analysePHPStanFixture(ENUM_CASE_NAMING_FIXTURE, 'iimba.enumCaseNaming');

    $allowed = [
        'значение одним словом' => 'case TopUp =',
        'значение из двух слов' => 'case HoldRelease =',
        'составное значение через точку' => 'case ChatModelsViewAny =',
    ];

    $allowedLines = array_map(
        static fn (string $code): int => phpstanFixtureLineOf(ENUM_CASE_NAMING_FIXTURE, $code),
        array_values($allowed),
    );

    expect(array_intersect($reported, $allowedLines))->toBeEmpty();
})->group('static-analysis');

test('правило проверяет ключи перечисления с числовыми значениями и сами значения не трогает', function (): void {
    $fixture = 'EnumCaseIntFixture.php';

    $reported = analysePHPStanFixture($fixture, 'iimba.enumCaseNaming');

    expect($reported)->toBe([phpstanFixtureLineOf($fixture, 'case second_place =')]);
})->group('static-analysis');
