<?php

declare(strict_types=1);

use App\Data\Provider\MediaGenerationRequestData;
use App\Data\Provider\MediaParameterData;
use App\Data\Provider\MediaSourceFileData;
use App\Enums\MediaFailureReason;
use App\Enums\MediaRequestStatus;
use App\Enums\MediaSourceFileField;
use App\Integrations\Contracts\MediaProvider;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Config;
use Illuminate\Support\Facades\Http;

/**
 * Временные файлы, оставленные скачиванием результата: их не должно
 * прибавляться после отказа.
 *
 * @return array<int, string>
 */
function temporaryMediaFiles(): array
{
    $files = glob(sys_get_temp_dir().'/fal-media-*');

    return $files === false ? [] : $files;
}

beforeEach(function (): void {
    Config::set('fal.key', 'test-key');
    Config::set('fal.platform_url', 'https://fal.test');
    Config::set('fal.queue_url', 'https://queue.fal.test');
    Config::set('fal.storage_url', 'https://rest.fal.test');
    Config::set('fal.proxy', 'http://proxy.test:4888');

    Http::preventStrayRequests();
});

/**
 * Запрос генерации модели, принимающей исходный файл только ссылкой:
 * содержимое такая модель не берёт, и файл уходит ей загрузкой
 * в хранилище провайдера.
 */
function uploadedSourceFileRequest(MediaSourceFileData $sourceFile): MediaGenerationRequestData
{
    return new MediaGenerationRequestData(
        modelCode: 'mirelo-ai/sfx-v1.5/video-to-audio',
        prompt: 'шаги по гравию',
        parameters: [],
        sourceFile: $sourceFile,
        sourceFileField: MediaSourceFileField::VideoUrl,
        promptField: 'text_prompt',
        uploadsSourceFile: true,
    );
}

/**
 * Запрос генерации к провайдеру. Число изображений — такой же параметр
 * его схемы входа, как остальные.
 */
function imageGenerationRequest(int $imagesCount = 1, ?MediaSourceFileData $sourceFile = null): MediaGenerationRequestData
{
    $parameters = [
        new MediaParameterData(name: 'image_size', value: 'square_hd'),
        new MediaParameterData(name: 'output_format', value: 'png'),
    ];

    if ($imagesCount > 1) {
        $parameters[] = new MediaParameterData(name: 'num_images', value: (string) $imagesCount);
    }

    return new MediaGenerationRequestData(
        modelCode: 'fal-ai/nano-banana-2',
        prompt: 'Кот в скафандре',
        parameters: $parameters,
        sourceFile: $sourceFile,
    );
}

test('постановка в очередь отправляет промпт и параметры и возвращает идентификатор запроса', function (): void {
    Http::fake([
        'queue.fal.test/fal-ai/nano-banana-2' => Http::response(['request_id' => 'req-42', 'status' => 'IN_QUEUE']),
    ]);

    $submission = app(MediaProvider::class)->submitGeneration(imageGenerationRequest(imagesCount: 3));

    expect($submission->isSubmitted)->toBeTrue()
        ->and($submission->requestId)->toBe('req-42')
        ->and($submission->failureReason)->toBeNull();

    Http::assertSent(function (Request $request): bool {
        return $request->url() === 'https://queue.fal.test/fal-ai/nano-banana-2'
            && $request->hasHeader('Authorization', 'Key test-key')
            && $request['prompt'] === 'Кот в скафандре'
            && $request['image_size'] === 'square_hd'
            && $request['output_format'] === 'png'
            && $request['num_images'] === 3;
    });
});

test('одно изображение не добавляет в запрос их количество', function (): void {
    Http::fake([
        'queue.fal.test/*' => Http::response(['request_id' => 'req-1']),
    ]);

    app(MediaProvider::class)->submitGeneration(imageGenerationRequest());

    Http::assertSent(fn (Request $request): bool => ! array_key_exists(key: 'num_images', array: (array) $request->data()));
});

test('исходное изображение уходит содержимым внутри тела запроса, без имени файла и адреса хранилища', function (): void {
    Http::fake([
        'queue.fal.test/*' => Http::response(['request_id' => 'req-7']),
    ]);

    $sourceFile = new MediaSourceFileData(mimeType: 'image/png', contents: 'двоичное-содержимое');

    app(MediaProvider::class)->submitGeneration(imageGenerationRequest(sourceFile: $sourceFile));

    Http::assertSent(function (Request $request) use ($sourceFile): bool {
        $body = (string) $request->body();

        return $request['image_url'] === 'data:image/png;base64,'.base64_encode($sourceFile->contents)
            && ! str_contains(haystack: $body, needle: 'user')
            && ! str_contains(haystack: $body, needle: 'generation_id');
    });
});

test('исходный файл модели, не берущей содержимое, уходит загрузкой в хранилище провайдера', function (): void {
    Http::fake([
        'rest.fal.test/storage/upload/initiate*' => Http::response([
            'file_url' => 'https://cdn.fal.test/files/source.mp4',
            'upload_url' => 'https://cdn.fal.test/upload/signed-1',
        ]),
        'cdn.fal.test/upload/*' => Http::response(status: 200),
        'queue.fal.test/*' => Http::response(['request_id' => 'req-upload']),
    ]);

    $sourceFile = new MediaSourceFileData(mimeType: 'video/mp4', contents: 'двоичное-содержимое-ролика');

    $submission = app(MediaProvider::class)->submitGeneration(uploadedSourceFileRequest($sourceFile));

    expect($submission->isSubmitted)->toBeTrue()
        ->and($submission->requestId)->toBe('req-upload');

    Http::assertSent(fn (Request $request): bool => $request->url() === 'https://rest.fal.test/storage/upload/initiate?storage_type=fal-cdn-v3'
        && $request->method() === 'POST'
        && $request['content_type'] === 'video/mp4'
        && $request['file_name'] === 'source.mp4');

    Http::assertSent(fn (Request $request): bool => $request->url() === 'https://cdn.fal.test/upload/signed-1'
        && $request->method() === 'PUT'
        && $request->body() === $sourceFile->contents);

    Http::assertSent(fn (Request $request): bool => str_contains(haystack: $request->url(), needle: 'queue.fal.test')
        && $request['video_url'] === 'https://cdn.fal.test/files/source.mp4'
        && ! str_contains(haystack: (string) $request->body(), needle: 'data:'));
});

test('отказ хранилища провайдера останавливает постановку запроса генерации', function (string $scenario): void {
    Http::fake(match ($scenario) {
        'адрес не выдан' => ['rest.fal.test/*' => Http::response(['detail' => 'forbidden'], 403)],
        'адресов в ответе нет' => ['rest.fal.test/*' => Http::response(['file_url' => 'https://cdn.fal.test/files/source.mp4'])],
        default => [
            'rest.fal.test/*' => Http::response([
                'file_url' => 'https://cdn.fal.test/files/source.mp4',
                'upload_url' => 'https://cdn.fal.test/upload/signed-1',
            ]),
            'cdn.fal.test/*' => Http::response(status: 500),
        ],
    });

    $submission = app(MediaProvider::class)->submitGeneration(uploadedSourceFileRequest(
        new MediaSourceFileData(mimeType: 'video/mp4', contents: 'двоичное-содержимое-ролика'),
    ));

    expect($submission->isSubmitted)->toBeFalse()
        ->and($submission->failureReason)->toBe(MediaFailureReason::ProviderError);

    Http::assertNotSent(fn (Request $request): bool => str_contains(haystack: $request->url(), needle: 'queue.fal.test'));
})->with([
    'адрес не выдан',
    'адресов в ответе нет',
    'содержимое не принято',
]);

test('явный размер уходит объектом, как его принимает схема входа', function (): void {
    Http::fake(['queue.fal.test/*' => Http::response(['request_id' => 'req-9'])]);

    app(MediaProvider::class)->submitGeneration(new MediaGenerationRequestData(
        modelCode: 'openai/gpt-image-2',
        prompt: 'Кот в скафандре',
        parameters: [
            new MediaParameterData(name: 'image_size', value: '1024x1536'),
            new MediaParameterData(name: 'quality', value: 'high'),
        ],
    ));

    Http::assertSent(function (Request $request): bool {
        return $request['image_size'] === ['width' => 1024, 'height' => 1536]
            && $request['quality'] === 'high';
    });
});

test('пресет размера уходит строкой', function (): void {
    Http::fake(['queue.fal.test/*' => Http::response(['request_id' => 'req-10'])]);

    app(MediaProvider::class)->submitGeneration(imageGenerationRequest());

    Http::assertSent(fn (Request $request): bool => $request['image_size'] === 'square_hd');
});

test('отказ провайдера при постановке в очередь возвращается причиной', function (): void {
    Http::fake([
        'queue.fal.test/*' => Http::response(['detail' => 'bad request'], 422),
    ]);

    $submission = app(MediaProvider::class)->submitGeneration(imageGenerationRequest());

    expect($submission->isSubmitted)->toBeFalse()
        ->and($submission->requestId)->toBeNull()
        ->and($submission->failureReason)->toBe(MediaFailureReason::ProviderError);
});

test('ответ без идентификатора запроса считается отказом провайдера', function (): void {
    Http::fake([
        'queue.fal.test/*' => Http::response(['status' => 'IN_QUEUE']),
    ]);

    $submission = app(MediaProvider::class)->submitGeneration(imageGenerationRequest());

    expect($submission->isSubmitted)->toBeFalse()
        ->and($submission->failureReason)->toBe(MediaFailureReason::ProviderError);
});

test('истёкший срок ожидания и недоступный прокси различаются причиной', function (string $message, MediaFailureReason $reason): void {
    Http::fake(['queue.fal.test/*' => fn () => throw new ConnectionException($message)]);

    expect(app(MediaProvider::class)->submitGeneration(imageGenerationRequest())->failureReason)->toBe($reason);
})->with([
    ['cURL error 28: Operation timed out', MediaFailureReason::Timeout],
    ['cURL error 7: Failed to connect to proxy', MediaFailureReason::ProxyUnavailable],
]);

test('без заданного прокси генерация в очередь не уходит', function (): void {
    Config::set('fal.proxy', '');
    Http::fake();

    $submission = app(MediaProvider::class)->submitGeneration(imageGenerationRequest());

    expect($submission->isSubmitted)->toBeFalse()
        ->and($submission->failureReason)->toBe(MediaFailureReason::ProxyUnavailable);

    Http::assertNothingSent();
});

test('в локальной разработке генерация уходит и без прокси', function (): void {
    app()->detectEnvironment(fn (): string => 'local');
    Config::set('fal.proxy', '');
    Http::fake([
        'queue.fal.test/fal-ai/nano-banana-2' => Http::response(['request_id' => 'req-42', 'status' => 'IN_QUEUE']),
    ]);

    $submission = app(MediaProvider::class)->submitGeneration(imageGenerationRequest());

    expect($submission->isSubmitted)->toBeTrue()
        ->and($submission->requestId)->toBe('req-42');
});

test('состояния провайдера приводятся к состояниям приложения', function (string $providerStatus, MediaRequestStatus $status): void {
    Http::fake([
        'queue.fal.test/fal-ai/nano-banana-2/requests/req-42/status' => Http::response(['status' => $providerStatus]),
    ]);

    $result = app(MediaProvider::class)->requestStatus(modelCode: 'fal-ai/nano-banana-2', requestId: 'req-42');

    expect($result->isKnown)->toBeTrue()
        ->and($result->status)->toBe($status);
})->with([
    ['IN_QUEUE', MediaRequestStatus::Queued],
    ['IN_PROGRESS', MediaRequestStatus::Running],
    ['COMPLETED', MediaRequestStatus::Completed],
]);

test('неизвестное состояние запроса считается отказом провайдера', function (): void {
    Http::fake([
        'queue.fal.test/*' => Http::response(['status' => 'НЕПОНЯТНО']),
    ]);

    $result = app(MediaProvider::class)->requestStatus(modelCode: 'fal-ai/nano-banana-2', requestId: 'req-42');

    expect($result->isKnown)->toBeFalse()
        ->and($result->failureReason)->toBe(MediaFailureReason::ProviderError);
});

test('результат приходит адресами изображений, а размер провайдера не переносится', function (): void {
    Http::fake([
        'queue.fal.test/fal-ai/nano-banana-2/requests/req-42' => Http::response(['images' => [
            ['url' => 'https://storage.fal.test/first.png', 'width' => 1024, 'height' => 1024],
            ['url' => 'https://storage.fal.test/second.png', 'width' => 1280, 'height' => 720],
        ]]),
    ]);

    $result = app(MediaProvider::class)->requestResult(modelCode: 'fal-ai/nano-banana-2', requestId: 'req-42');

    expect($result->isCompleted)->toBeTrue()
        ->and($result->files)->toHaveCount(2)
        ->and($result->files[0]->url)->toBe('https://storage.fal.test/first.png')
        ->and($result->files[1]->url)->toBe('https://storage.fal.test/second.png');
});

test('состояние и результат запроса читаются по владельцу и приложению', function (string $method, string $suffix): void {
    Http::fake([
        'queue.fal.test/fal-ai/flux-1/requests/req-42*' => Http::response([
            'status' => 'COMPLETED',
            'images' => [['url' => 'https://storage.fal.test/first.png', 'width' => 512, 'height' => 512]],
        ]),
    ]);

    app(MediaProvider::class)->{$method}(modelCode: 'fal-ai/flux-1/schnell', requestId: 'req-42');

    Http::assertSent(fn (Request $request): bool => $request->url() === 'https://queue.fal.test/fal-ai/flux-1/requests/req-42'.$suffix);
})->with([
    ['requestStatus', '/status'],
    ['requestResult', ''],
]);

test('изображение без размеров остаётся в результате', function (): void {
    Http::fake([
        'queue.fal.test/*' => Http::response(['images' => [
            ['url' => 'https://storage.fal.test/first.jpg', 'width' => null, 'height' => null],
        ]]),
    ]);

    $result = app(MediaProvider::class)->requestResult(modelCode: 'openai/gpt-image-2', requestId: 'req-42');

    expect($result->isCompleted)->toBeTrue()
        ->and($result->files)->toHaveCount(1)
        ->and($result->files[0]->url)->toBe('https://storage.fal.test/first.jpg');
});

test('единственный файл результата читается и списком под тем же ключом', function (): void {
    Http::fake([
        'queue.fal.test/*' => Http::response(['model' => 'sfx-1.6', 'audio' => [
            ['url' => 'https://storage.fal.test/generated_audio.wav', 'content_type' => 'audio/wav'],
        ]]),
    ]);

    $result = app(MediaProvider::class)->requestResult(modelCode: 'mirelo-ai/sfx1.6/text-to-audio', requestId: 'req-42');

    expect($result->isCompleted)->toBeTrue()
        ->and($result->files)->toHaveCount(1)
        ->and($result->files[0]->url)->toBe('https://storage.fal.test/generated_audio.wav');
});

test('текст результата читается всеми ключами, которыми его называют модели', function (string $key): void {
    Http::fake([
        'queue.fal.test/*' => Http::response([$key => '  Проверка расшифровки.  ', 'partial' => false]),
    ]);

    $result = app(MediaProvider::class)->requestResult(modelCode: 'nvidia/nemotron-asr-multilingual/asr', requestId: 'req-42');

    expect($result->isCompleted)->toBeTrue()
        ->and($result->files)->toBeEmpty()
        ->and($result->text)->toBe('Проверка расшифровки.');
})->with(['text', 'transcript', 'transcription', 'output']);

test('результат без изображений считается отказом провайдера', function (): void {
    Http::fake([
        'queue.fal.test/*' => Http::response(['images' => []]),
    ]);

    $result = app(MediaProvider::class)->requestResult(modelCode: 'fal-ai/nano-banana-2', requestId: 'req-42');

    expect($result->isCompleted)->toBeFalse()
        ->and($result->files)->toBeEmpty()
        ->and($result->failureReason)->toBe(MediaFailureReason::ProviderError);
});

test('изображение результата скачивается через прокси во временный файл', function (): void {
    Http::fake([
        'storage.fal.test/*' => Http::response('содержимое-файла'),
    ]);

    $download = app(MediaProvider::class)->downloadFile('https://storage.fal.test/first.png');

    expect($download->isDownloaded)->toBeTrue()
        ->and($download->path)->toBeString()
        ->and($download->failureReason)->toBeNull();

    $path = $download->path ?? '';

    expect(file_get_contents($path))->toBe('содержимое-файла');

    unlink($path);
});

test('несостоявшееся скачивание возвращает причину отказа и временного файла не оставляет', function (
    callable $stub,
    MediaFailureReason $reason,
): void {
    Http::fake(['storage.fal.test/*' => $stub()]);

    $before = temporaryMediaFiles();

    $download = app(MediaProvider::class)->downloadFile('https://storage.fal.test/first.png');

    expect($download->isDownloaded)->toBeFalse()
        ->and($download->path)->toBeNull()
        ->and($download->failureReason)->toBe($reason)
        ->and(temporaryMediaFiles())->toBe($before);
})->with([
    'хранилище ответило ошибкой' => [fn (): callable => fn () => Http::response('', 404), MediaFailureReason::ProviderError],
    'соединение не установлено' => [fn (): callable => fn () => Http::failedConnection(), MediaFailureReason::ProxyUnavailable],
    'ответ не пришёл вовремя' => [fn (): callable => fn () => throw new ConnectionException('cURL error 28: Operation timed out'), MediaFailureReason::Timeout],
    'пустой файл' => [fn (): callable => fn () => Http::response(''), MediaFailureReason::ProviderError],
]);

test('скачивание без заданного прокси отказывает недоступностью прокси', function (): void {
    Config::set('fal.proxy', '');

    $download = app(MediaProvider::class)->downloadFile('https://storage.fal.test/first.png');

    expect($download->isDownloaded)->toBeFalse()
        ->and($download->failureReason)->toBe(MediaFailureReason::ProxyUnavailable);
});

test('отказ проверки содержимого отличается от прочих отказов провайдера', function (): void {
    Http::fake([
        'queue.fal.test/*' => Http::response([
            'detail' => [['type' => 'content_policy_violation', 'msg' => 'material flagged by a content checker']],
        ], 422),
    ]);

    $submission = app(MediaProvider::class)->submitGeneration(imageGenerationRequest());

    expect($submission->isSubmitted)->toBeFalse()
        ->and($submission->failureReason)->toBe(MediaFailureReason::ContentRejected)
        ->and($submission->failureReason?->isConnectionFailure())->toBeFalse();
});

test('отказ проверки содержимого узнаётся и в ответе на запрос результата', function (): void {
    Http::fake([
        'queue.fal.test/*/requests/*/status' => Http::response(['status' => 'COMPLETED']),
        'queue.fal.test/*/requests/*' => Http::response([
            'detail' => ['type' => 'content_policy_violation'],
        ], 422),
    ]);

    $result = app(MediaProvider::class)->requestResult(modelCode: 'fal-ai/lyria3/pro', requestId: 'req-1');

    expect($result->isCompleted)->toBeFalse()
        ->and($result->failureReason)->toBe(MediaFailureReason::ContentRejected);
});
