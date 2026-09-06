<?php

declare(strict_types=1);

use App\Enums\ImageGenerationFailureReason;
use App\Enums\ImageGenerationStatus;
use App\Enums\ImageParameter;
use App\Models\ImageGeneration;
use App\Models\User;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;

test('генерация в очереди отменяема и занимает место в пределе одновременных', function (): void {
    $generation = ImageGeneration::factory()->create();

    expect($generation->status)->toBe(ImageGenerationStatus::Queued)
        ->and($generation->isCancellable())->toBeTrue()
        ->and($generation->isPending())->toBeTrue();
});

test('начатая генерация больше не отменяема', function (): void {
    $generation = ImageGeneration::factory()->running()->create();

    expect($generation->isCancellable())->toBeFalse()
        ->and($generation->isPending())->toBeTrue()
        ->and($generation->provider_request_id)->not->toBeNull();
});

test('завершённая генерация не занимает место и не отменяема', function (ImageGeneration $generation): void {
    expect($generation->isPending())->toBeFalse()
        ->and($generation->isCancellable())->toBeFalse();
})->with([
    'готова' => fn (): ImageGeneration => ImageGeneration::factory()->succeeded()->create(),
    'ошибка' => fn (): ImageGeneration => ImageGeneration::factory()->failed()->create(),
    'отменена' => fn (): ImageGeneration => ImageGeneration::factory()->cancelled()->create(),
]);

test('причина отказа читается перечислением и объясняется пользователю', function (): void {
    $generation = ImageGeneration::factory()->failed(ImageGenerationFailureReason::HoldExpired)->create()->fresh();

    expect($generation->failure_reason)->toBe(ImageGenerationFailureReason::HoldExpired)
        ->and($generation->failure_reason->label())->toBe('Генерация не завершилась за отведённое время');
});

test('выбранные параметры сохраняются и читаются по имени параметра', function (): void {
    $generation = ImageGeneration::factory()->create()->fresh();

    expect($generation->parameterValue(ImageParameter::ImageSize))->toBe('square_hd')
        ->and($generation->parameterValue(ImageParameter::Resolution))->toBeNull();
});

test('генерация принадлежит только своему владельцу', function (): void {
    $owner = User::factory()->create();
    $stranger = User::factory()->create();
    $generation = ImageGeneration::factory()->create(['user_id' => $owner->id]);

    expect($generation->belongsToUser($owner))->toBeTrue()
        ->and($generation->belongsToUser($stranger))->toBeFalse();
});

test('исходное изображение хранится в своей коллекции одним файлом, результаты — в своей', function (): void {
    Storage::fake('s3');

    $generation = ImageGeneration::factory()->succeeded()->create();

    $generation->addMedia(UploadedFile::fake()->image('source.jpg'))->toMediaCollection(ImageGeneration::SOURCE_COLLECTION);
    $generation->addMedia(UploadedFile::fake()->image('first.png'))->toMediaCollection(ImageGeneration::RESULT_COLLECTION);
    $generation->addMedia(UploadedFile::fake()->image('second.png'))->toMediaCollection(ImageGeneration::RESULT_COLLECTION);

    $generation->refresh();

    expect($generation->sourceImage())->not->toBeNull()
        ->and($generation->resultImages())->toHaveCount(2)
        ->and($generation->isReusableAsSource())->toBeTrue();

    $generation->addMedia(UploadedFile::fake()->image('another-source.jpg'))->toMediaCollection(ImageGeneration::SOURCE_COLLECTION);
    $generation->refresh();

    expect($generation->getMedia(ImageGeneration::SOURCE_COLLECTION))->toHaveCount(1);
});

test('путь файла в хранилище строится по идентификатору записи медиатеки', function (): void {
    Storage::fake('s3');

    $generation = ImageGeneration::factory()->create();
    $media = $generation->addMedia(UploadedFile::fake()->image('source.jpg'))
        ->toMediaCollection(ImageGeneration::SOURCE_COLLECTION);

    expect($media->getPathRelativeToRoot())->toStartWith($media->uuid.'/')
        ->and($media->disk)->toBe('s3');
});

test('удалённая генерация остаётся видимой администратору', function (): void {
    $generation = ImageGeneration::factory()->succeeded()->create();

    $generation->delete();

    expect(ImageGeneration::query()->whereKey($generation->id)->exists())->toBeFalse()
        ->and(ImageGeneration::query()->withTrashed()->whereKey($generation->id)->exists())->toBeTrue();
});
