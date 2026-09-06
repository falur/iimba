<?php

declare(strict_types=1);

const SET_RAW_ATTRIBUTES_FIXTURE = 'SetRawAttributesFixture.php';

test('правило запрещает переписывать атрибуты записи пачкой', function (): void {
    $reported = analysePHPStanFixture(SET_RAW_ATTRIBUTES_FIXTURE, 'iimba.setRawAttributes');

    expect($reported)->toBe([
        phpstanFixtureLineOf(SET_RAW_ATTRIBUTES_FIXTURE, '$generation->setRawAttributes($locked->getAttributes())'),
    ]);
})->group('static-analysis');

test('правило не трогает присваивание свойств и чтение атрибутов', function (): void {
    $reported = analysePHPStanFixture(SET_RAW_ATTRIBUTES_FIXTURE, 'iimba.setRawAttributes');

    $allowed = [
        'присваивание свойства' => '$generation->status = $locked->status;',
        'чтение атрибутов' => 'count($generation->getAttributes())',
    ];

    $allowedLines = array_map(
        static fn (string $code): int => phpstanFixtureLineOf(SET_RAW_ATTRIBUTES_FIXTURE, $code),
        array_values($allowed),
    );

    expect(array_intersect($reported, $allowedLines))->toBeEmpty();
})->group('static-analysis');
