<?php

declare(strict_types=1);

/**
 * Медиа локальной разработки держатся на согласии трёх файлов, которые ничем
 * друг с другом не связаны: стека `docker/dev`, образца окружения и настроек
 * диска. Разойдясь, они не ломают ни один тест — диск `s3` с пустыми доступами
 * молча возвращает `false` на запись, потому что у него `throw => false`,
 * и загрузка файла просто перестаёт работать в интерфейсе. Отсюда проверки
 * по содержимому.
 */
function developmentCompose(): string
{
    return (string) file_get_contents(base_path('docker/dev/compose.yaml'));
}

function environmentExample(): string
{
    return (string) file_get_contents(base_path('.env.example'));
}

test('локальный стек поднимает объектное хранилище', function (): void {
    $compose = developmentCompose();

    expect($compose)->toContain('minio:')
        ->and($compose)->toContain('minio-data:');
});

test('бакет заводится при подъёме стека, а не руками', function (): void {
    // Сам minio бакета не создаёт: без разовой подготовки первая же загрузка
    // упёрлась бы в несуществующий бакет.
    $compose = developmentCompose();

    expect($compose)->toContain('minio-bucket:')
        ->and($compose)->toContain('mc mb --ignore-existing')
        ->and($compose)->toContain('mc anonymous set download');
});

test('приложение и воркер стартуют после готовности бакета', function (): void {
    expect(mb_substr_count(developmentCompose(), 'condition: service_completed_successfully'))->toBe(2);
});

test('образец окружения ведёт медиа в объектное хранилище', function (): void {
    // Диск `public` отдавал бы файлы обработчиками PHP и расходился бы
    // с рабочим сервером, где медиа лежат в Timeweb Object Storage.
    expect(environmentExample())->toContain('MEDIA_DISK=s3')
        ->and(environmentExample())->toContain('AWS_ENDPOINT=http://minio:9000')
        ->and(environmentExample())->toContain('AWS_USE_PATH_STYLE_ENDPOINT=true');
});

test('адрес медиа для браузера совпадает с пробросом порта хранилища', function (): void {
    // По `AWS_URL` браузер забирает картинки, а `FORWARD_MINIO_PORT` этот адрес
    // и открывает наружу. Их разъезд оставляет медиа битыми, и виден он только
    // глазами на странице.
    $example = environmentExample();

    preg_match(pattern: '/^FORWARD_MINIO_PORT=(\d+)$/m', subject: $example, matches: $port);
    preg_match(pattern: '/^AWS_URL=http:\/\/localhost:(\d+)\//m', subject: $example, matches: $url);

    expect($port[1] ?? null)->not->toBeNull()
        ->and($url[1] ?? null)->toBe($port[1] ?? null);
});

test('объектное хранилище остаётся только в локальном стеке', function (): void {
    // На рабочем сервере медиа хранит Timeweb: свой minio там был бы вторым
    // хранилищем, о котором приложение не знает.
    expect((string) file_get_contents(base_path('docker/production/compose.yaml')))
        ->not->toContain('minio');
});
