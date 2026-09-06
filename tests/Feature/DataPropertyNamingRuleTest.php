<?php

declare(strict_types=1);

const DATA_PROPERTY_NAMING_FIXTURE = 'DataPropertyNamingFixture.php';

test('правило требует camelCase у свойств Data-объекта', function (): void {
    $reported = analysePHPStanFixture(DATA_PROPERTY_NAMING_FIXTURE, 'iimba.dataPropertyNaming');

    $forbidden = [
        'обычное свойство в snake_case' => 'public ?string $failure_reason',
        'продвинутое свойство в snake_case' => 'public int $chat_model_id',
        'продвинутое свойство в PascalCase' => 'public string $ContextDepth',
        'аббревиатура подряд заглавными' => 'public string $providerID',
    ];

    $expected = array_map(
        static fn (string $code): int => phpstanFixtureLineOf(DATA_PROPERTY_NAMING_FIXTURE, $code),
        array_values($forbidden),
    );

    sort($expected);
    sort($reported);

    expect($reported)->toBe($expected);
})->group('static-analysis');

test('правило не трогает свойства Data-объекта в camelCase', function (): void {
    $reported = analysePHPStanFixture(DATA_PROPERTY_NAMING_FIXTURE, 'iimba.dataPropertyNaming');

    $allowed = [
        'простое имя' => 'public int $chatModelId',
        'признак состояния' => 'public bool $isProviderAvailable',
        'имя с числом внутри' => 'public int $inputPricePer1000Tokens',
    ];

    $allowedLines = array_map(
        static fn (string $code): int => phpstanFixtureLineOf(DATA_PROPERTY_NAMING_FIXTURE, $code),
        array_values($allowed),
    );

    expect(array_intersect($reported, $allowedLines))->toBeEmpty();
})->group('static-analysis');

test('правило не трогает свойства обычного класса', function (): void {
    $reported = analysePHPStanFixture('PlainPropertyNamingFixture.php', 'iimba.dataPropertyNaming');

    expect($reported)->toBeEmpty();
})->group('static-analysis');
