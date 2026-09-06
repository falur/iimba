<?php

declare(strict_types=1);

const MASS_ASSIGNMENT_FIXTURE = 'MassAssignmentFixture.php';

test('правила запрещают заполнение записи массивом атрибутов', function (): void {
    $reported = analysePHPStanFixture(MASS_ASSIGNMENT_FIXTURE, 'iimba.modelMassAssignment');

    $forbidden = [
        'конструктор с атрибутами' => 'new ChatMessage([',
        'fill на модели' => '$message->fill(',
        'update на модели' => '$message->update(',
        'create статически' => 'ChatMessage::create(',
        'create на построителе' => 'ChatMessage::query()->create(',
        'firstOrNew на построителе' => 'query()->firstOrNew(',
        'create на связи' => 'messages()->create(',
        'createMany на связи' => 'messages()->createMany(',
    ];

    $expected = array_map(
        static fn (string $code): int => phpstanFixtureLineOf(MASS_ASSIGNMENT_FIXTURE, $code),
        array_values($forbidden),
    );

    sort($expected);
    sort($reported);

    expect($reported)->toBe($expected);
})->group('static-analysis');

test('правила не трогают массовое обновление, фабрики и присваивание свойств', function (): void {
    $reported = analysePHPStanFixture(MASS_ASSIGNMENT_FIXTURE, 'iimba.modelMassAssignment');

    $allowed = [
        'массовое обновление одним запросом' => "->where('content', '')->update(",
        'фабрика модели' => 'ChatMessage::factory()->create(',
        'присваивание свойств' => '$message->save();',
    ];

    $allowedLines = array_map(
        static fn (string $code): int => phpstanFixtureLineOf(MASS_ASSIGNMENT_FIXTURE, $code),
        array_values($allowed),
    );

    expect(array_intersect($reported, $allowedLines))->toBeEmpty();
})->group('static-analysis');
