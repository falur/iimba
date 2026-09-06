<?php

declare(strict_types=1);

use App\Data\Image\ImageGenerationParameterData;
use App\Data\Provider\MediaGenerationRequestData;
use App\Data\Provider\MediaSourceImageData;
use App\Enums\ImageParameter;
use App\Enums\MediaFailureReason;
use App\Enums\MediaRequestStatus;
use App\Integrations\Contracts\MediaProvider;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Config;
use Illuminate\Support\Facades\Http;

beforeEach(function (): void {
    Config::set('fal.key', 'test-key');
    Config::set('fal.platform_url', 'https://fal.test');
    Config::set('fal.queue_url', 'https://queue.fal.test');
    Config::set('fal.proxy', 'http://proxy.test:4888');

    Http::preventStrayRequests();
});

/**
 * Запрос генерации к провайдеру.
 */
function imageGenerationRequest(int $imagesCount = 1, ?MediaSourceImageData $sourceImage = null): MediaGenerationRequestData
{
    return new MediaGenerationRequestData(
        modelCode: 'fal-ai/nano-banana-2',
        prompt: 'Кот в скафандре',
        parameters: [
            new ImageGenerationParameterData(name: ImageParameter::ImageSize, value: 'square_hd'),
            new ImageGenerationParameterData(name: ImageParameter::OutputFormat, value: 'png'),
        ],
        imagesCount: $imagesCount,
        sourceImage: $sourceImage,
    );
}

test('постановка в очередь отправляет промпт и параметры и возвращает идентификатор запроса', function (): void {
    Http::fake([
        'queue.fal.test/fal-ai/nano-banana-2' => Http::response(['request_id' => 'req-42', 'status' => 'IN_QUEUE']),
    ]);

    $submission = app(MediaProvider::class)->submitImageGeneration(imageGenerationRequest(imagesCount: 3));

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

    app(MediaProvider::class)->submitImageGeneration(imageGenerationRequest());

    Http::assertSent(fn (Request $request): bool => ! array_key_exists(key: 'num_images', array: (array) $request->data()));
});

test('исходное изображение уходит содержимым внутри тела запроса, без имени файла и адреса хранилища', function (): void {
    Http::fake([
        'queue.fal.test/*' => Http::response(['request_id' => 'req-7']),
    ]);

    $sourceImage = new MediaSourceImageData(mimeType: 'image/png', contents: 'двоичное-содержимое');

    app(MediaProvider::class)->submitImageGeneration(imageGenerationRequest(sourceImage: $sourceImage));

    Http::assertSent(function (Request $request) use ($sourceImage): bool {
        $body = (string) $request->body();

        return $request['image_url'] === 'data:image/png;base64,'.base64_encode($sourceImage->contents)
            && ! str_contains(haystack: $body, needle: 'user')
            && ! str_contains(haystack: $body, needle: 'generation_id');
    });
});

test('явный размер уходит объектом, как его принимает схема входа', function (): void {
    Http::fake(['queue.fal.test/*' => Http::response(['request_id' => 'req-9'])]);

    app(MediaProvider::class)->submitImageGeneration(new MediaGenerationRequestData(
        modelCode: 'openai/gpt-image-2',
        prompt: 'Кот в скафандре',
        parameters: [
            new ImageGenerationParameterData(name: ImageParameter::ImageSize, value: '1024x1536'),
            new ImageGenerationParameterData(name: ImageParameter::Quality, value: 'high'),
        ],
        imagesCount: 1,
    ));

    Http::assertSent(function (Request $request): bool {
        return $request['image_size'] === ['width' => 1024, 'height' => 1536]
            && $request['quality'] === 'high';
    });
});

test('пресет размера уходит строкой', function (): void {
    Http::fake(['queue.fal.test/*' => Http::response(['request_id' => 'req-10'])]);

    app(MediaProvider::class)->submitImageGeneration(imageGenerationRequest());

    Http::assertSent(fn (Request $request): bool => $request['image_size'] === 'square_hd');
});

test('отказ провайдера при постановке в очередь возвращается причиной', function (): void {
    Http::fake([
        'queue.fal.test/*' => Http::response(['detail' => 'bad request'], 422),
    ]);

    $submission = app(MediaProvider::class)->submitImageGeneration(imageGenerationRequest());

    expect($submission->isSubmitted)->toBeFalse()
        ->and($submission->requestId)->toBeNull()
        ->and($submission->failureReason)->toBe(MediaFailureReason::ProviderError);
});

test('ответ без идентификатора запроса считается отказом провайдера', function (): void {
    Http::fake([
        'queue.fal.test/*' => Http::response(['status' => 'IN_QUEUE']),
    ]);

    $submission = app(MediaProvider::class)->submitImageGeneration(imageGenerationRequest());

    expect($submission->isSubmitted)->toBeFalse()
        ->and($submission->failureReason)->toBe(MediaFailureReason::ProviderError);
});

test('истёкший срок ожидания и недоступный прокси различаются причиной', function (string $message, MediaFailureReason $reason): void {
    Http::fake(['queue.fal.test/*' => fn () => throw new ConnectionException($message)]);

    expect(app(MediaProvider::class)->submitImageGeneration(imageGenerationRequest())->failureReason)->toBe($reason);
})->with([
    ['cURL error 28: Operation timed out', MediaFailureReason::Timeout],
    ['cURL error 7: Failed to connect to proxy', MediaFailureReason::ProxyUnavailable],
]);

test('без заданного прокси генерация в очередь не уходит', function (): void {
    Config::set('fal.proxy', '');
    Http::fake();

    $submission = app(MediaProvider::class)->submitImageGeneration(imageGenerationRequest());

    expect($submission->isSubmitted)->toBeFalse()
        ->and($submission->failureReason)->toBe(MediaFailureReason::ProxyUnavailable);

    Http::assertNothingSent();
});

test('состояния провайдера приводятся к состояниям приложения', function (string $providerStatus, MediaRequestStatus $status): void {
    Http::fake([
        'queue.fal.test/fal-ai/nano-banana-2/requests/req-42/status' => Http::response(['status' => $providerStatus]),
    ]);

    $result = app(MediaProvider::class)->imageRequestStatus(modelCode: 'fal-ai/nano-banana-2', requestId: 'req-42');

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

    $result = app(MediaProvider::class)->imageRequestStatus(modelCode: 'fal-ai/nano-banana-2', requestId: 'req-42');

    expect($result->isKnown)->toBeFalse()
        ->and($result->failureReason)->toBe(MediaFailureReason::ProviderError);
});

test('результат приходит изображениями с их фактическими размерами', function (): void {
    Http::fake([
        'queue.fal.test/fal-ai/nano-banana-2/requests/req-42' => Http::response(['images' => [
            ['url' => 'https://storage.fal.test/first.png', 'width' => 1024, 'height' => 1024],
            ['url' => 'https://storage.fal.test/second.png', 'width' => 1280, 'height' => 720],
        ]]),
    ]);

    $result = app(MediaProvider::class)->imageRequestResult(modelCode: 'fal-ai/nano-banana-2', requestId: 'req-42');

    expect($result->isCompleted)->toBeTrue()
        ->and($result->images)->toHaveCount(2)
        ->and($result->images[0]->url)->toBe('https://storage.fal.test/first.png')
        ->and($result->images[0]->width)->toBe(1024)
        ->and($result->images[0]->height)->toBe(1024)
        ->and($result->images[1]->width)->toBe(1280)
        ->and($result->images[1]->height)->toBe(720);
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
    ['imageRequestStatus', '/status'],
    ['imageRequestResult', ''],
]);

test('изображение без размеров остаётся в результате', function (): void {
    Http::fake([
        'queue.fal.test/*' => Http::response(['images' => [
            ['url' => 'https://storage.fal.test/first.jpg', 'width' => null, 'height' => null],
        ]]),
    ]);

    $result = app(MediaProvider::class)->imageRequestResult(modelCode: 'openai/gpt-image-2', requestId: 'req-42');

    expect($result->isCompleted)->toBeTrue()
        ->and($result->images)->toHaveCount(1)
        ->and($result->images[0]->url)->toBe('https://storage.fal.test/first.jpg')
        ->and($result->images[0]->width)->toBeNull()
        ->and($result->images[0]->height)->toBeNull();
});

test('результат без изображений считается отказом провайдера', function (): void {
    Http::fake([
        'queue.fal.test/*' => Http::response(['images' => []]),
    ]);

    $result = app(MediaProvider::class)->imageRequestResult(modelCode: 'fal-ai/nano-banana-2', requestId: 'req-42');

    expect($result->isCompleted)->toBeFalse()
        ->and($result->images)->toBeEmpty()
        ->and($result->failureReason)->toBe(MediaFailureReason::ProviderError);
});

test('изображение результата скачивается через прокси', function (): void {
    Http::fake([
        'storage.fal.test/*' => Http::response('содержимое-файла'),
    ]);

    $contents = app(MediaProvider::class)->downloadImage('https://storage.fal.test/first.png');

    expect($contents)->toBe('содержимое-файла');
});

test('несостоявшееся скачивание возвращает пустой результат, а не исключение', function (): void {
    Http::fake(['storage.fal.test/*' => Http::response('', 404)]);

    expect(app(MediaProvider::class)->downloadImage('https://storage.fal.test/first.png'))->toBeNull();

    Http::fake(['storage.fal.test/*' => Http::failedConnection()]);

    expect(app(MediaProvider::class)->downloadImage('https://storage.fal.test/first.png'))->toBeNull();
});
