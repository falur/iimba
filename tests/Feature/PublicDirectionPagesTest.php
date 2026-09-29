<?php

declare(strict_types=1);

use App\Models\User;

test('пункт меню открывает обзор пяти возможностей со ссылками на описания', function (): void {
    $html = (string) $this->get(route('tools.index'))->assertOk()->getContent();
    $document = new DOMDocument;
    $document->loadHTML(source: $html, options: LIBXML_NOERROR | LIBXML_NOWARNING);
    $xpath = new DOMXPath($document);

    expect($xpath->query('//h1[normalize-space(.)="Возможности"]')?->length)->toBe(1);
    expect($xpath->query('//nav[@aria-label="Основная навигация"]/a[@aria-current="page" and @href="'.route('tools.index').'"]')?->length)->toBe(1);
    expect($xpath->query('//section[@aria-labelledby="directions-list"]//a[@href]')?->length)->toBe(5);

    foreach (['chat', 'images', 'video', 'audio', 'image-editor'] as $kind) {
        expect($xpath->query('//section[@aria-labelledby="directions-list"]//a[@href="'.route('tools.show', ['kind' => $kind]).'"]')?->length)->toBe(1);
    }

    expect($html)->toContain('rel="canonical" href="'.route('tools.index').'"');
});

test('каждое публичное направление имеет текст, CTA, SEO и микроразметку', function (string $kind, string $heading, string $cta): void {
    $response = $this->get(route('tools.show', ['kind' => $kind]))->assertOk();
    $html = (string) $response->getContent();

    expect($html)
        ->toContain('<h1 class=')
        ->toContain($heading)
        ->toContain('Как начать')
        ->toContain('Как формируется стоимость')
        ->toContain('Частые вопросы')
        ->toContain('"@type": "Service"')
        ->toContain('"@type": "BreadcrumbList"')
        ->toContain('href="'.route('tools.index').'"')
        ->toContain('href="'.route($cta).'"')
        ->toContain('rel="canonical" href="'.route('tools.show', ['kind' => $kind]).'"');

    expect(substr_count($html, '<h1'))->toBe(1);
})->with([
    ['chat', 'Чат с нейросетью для текста и идей', 'chats.index'],
    ['images', 'Генерация изображений по описанию', 'images.index'],
    ['video', 'Генерация видео с нейросетью', 'videos.index'],
    ['audio', 'Генерация аудио и работа со звуком', 'audio.index'],
    ['image-editor', 'Редактор изображений онлайн', 'image-editor'],
]);

test('неизвестное направление отвечает 404', function (): void {
    $this->get('/tools/unknown')->assertNotFound();
});

test('хлебные крошки обзора и направления совпадают с видимым путём', function (): void {
    foreach ([
        [route('tools.index'), 2, 'Возможности'],
        [route('tools.show', ['kind' => 'chat']), 3, 'Чат с нейросетью для текста и идей'],
    ] as [$url, $count, $current]) {
        $html = (string) $this->get($url)->assertOk()->getContent();
        $document = new DOMDocument;
        $document->loadHTML(source: $html, options: LIBXML_NOERROR | LIBXML_NOWARNING);
        $xpath = new DOMXPath($document);

        expect($xpath->query('//nav[@aria-label="Навигация по разделу"]//*[@aria-current="page" and normalize-space(.)="'.$current.'"]')?->length)->toBe(1);

        $breadcrumb = null;

        foreach ($xpath->query('//script[@type="application/ld+json"]') as $script) {
            $schema = json_decode(json: $script->textContent, flags: JSON_THROW_ON_ERROR);

            if ($schema instanceof stdClass && ($schema->{'@type'} ?? null) === 'BreadcrumbList') {
                $breadcrumb = $schema;
            }
        }

        expect($breadcrumb)->not->toBeNull();
        expect($breadcrumb->itemListElement)->toHaveCount($count);
        expect($breadcrumb->itemListElement[1]->name)->toBe('Возможности');
        expect($breadcrumb->itemListElement[1]->item)->toBe(route('tools.index'));
        expect($breadcrumb->itemListElement[$count - 1]->name)->toBe($current);
    }
});

test('главная открывает все направления и редактор обычными ссылками', function (): void {
    $html = (string) $this->get('/')->assertOk()->getContent();

    foreach (['chat', 'images', 'video', 'audio', 'image-editor'] as $kind) {
        expect($html)->toContain('href="'.route('tools.show', ['kind' => $kind]).'"');
    }

    expect($html)->toContain('Мультимедиа-студия');
});

test('человек с незавершённым профилем видит публичные страницы', function (): void {
    $user = User::factory()->withoutProfile()->create();

    $this->actingAs($user)->get(route('tools.show', ['kind' => 'chat']))->assertOk();
    $this->actingAs($user)->get(route('tools.index'))->assertOk();
    $this->actingAs($user)->get('/')->assertOk();
});
