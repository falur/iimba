<?php

declare(strict_types=1);

use App\Actions\Audio\GenerateAudioVoicePreviews;
use App\Enums\AudioVoicePreviewState;
use App\Livewire\Audio\Audios;
use App\Models\AudioModel;
use App\Models\AudioVoice;
use App\Models\User;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Config;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Sleep;
use Livewire\Livewire;

beforeEach(function (): void {
    Storage::fake('s3');
    Sleep::fake();

    Config::set('fal.key', 'test-key');
    Config::set('fal.queue_url', 'https://queue.fal.test');
    Config::set('fal.proxy', 'http://proxy.test:4888');

    Http::preventStrayRequests();
});

/**
 * Ответы провайдера на съёмку образца.
 */
function fakeVoicePreviewResponses(bool $submitFails = false, bool $connectionFails = false): void
{
    Http::fake([
        'queue.fal.test/*/requests/*/status' => Http::response(['status' => 'COMPLETED']),
        'queue.fal.test/*/requests/*' => Http::response(['audio' => ['url' => 'https://storage.fal.test/preview.mp3']]),
        'queue.fal.test/*' => match (true) {
            $connectionFails => Http::failedConnection(),
            $submitFails => Http::response(['detail' => 'unknown voice'], 422),
            default => Http::response(['request_id' => 'req-voice', 'status' => 'IN_QUEUE']),
        },
        'storage.fal.test/*' => Http::response('содержимое-образца'),
    ]);
}

/**
 * Тело запроса образца, ушедшего провайдеру.
 *
 * @return array<string, mixed>
 */
function submittedPreviewBody(): array
{
    $body = [];

    Http::recorded(function (Request $request) use (&$body): bool {
        if ($request->method() === 'POST' && ! str_contains($request->url(), '/requests/')) {
            $body = $request->data();
        }

        return true;
    });

    return $body;
}

test('команда снимает образец и прикрепляет его к голосу', function (): void {
    fakeVoicePreviewResponses();

    $voice = AudioVoice::factory()->withoutPreview()->create();

    $result = app(GenerateAudioVoicePreviews::class)->handle();

    $voice->refresh();

    expect($result->ready)->toBe(1)
        ->and($result->unsupported)->toBe(0)
        ->and($voice->preview_state)->toBe(AudioVoicePreviewState::Ready)
        ->and($voice->hasPreview())->toBeTrue()
        ->and($voice->previewAudio()?->file_name)->toBe('preview.mp3')
        ->and($voice->previewAudio()?->disk)->toBe('s3');
});

test('образец озвучивает одну и ту же фразу полем текста модели', function (): void {
    fakeVoicePreviewResponses();

    $voice = AudioVoice::factory()->withoutPreview()->create(['voice_id' => 'ru-RU-Alena']);

    app(GenerateAudioVoicePreviews::class)->handle();

    $body = submittedPreviewBody();

    expect($body['text'] ?? null)->toBe(GenerateAudioVoicePreviews::PREVIEW_PHRASE)
        ->and($body['voice'] ?? null)->toBe('ru-RU-Alena')
        ->and($voice->refresh()->preview_state)->toBe(AudioVoicePreviewState::Ready);
});

test('непринятый провайдером голос помечается неподдерживаемым и уходит в журнал', function (): void {
    Log::spy();
    fakeVoicePreviewResponses(submitFails: true);

    $voice = AudioVoice::factory()->withoutPreview()->create();

    $result = app(GenerateAudioVoicePreviews::class)->handle();

    expect($result->unsupported)->toBe(1)
        ->and($result->ready)->toBe(0)
        ->and($voice->refresh()->preview_state)->toBe(AudioVoicePreviewState::Unsupported)
        ->and($voice->isAvailableForNewRequests())->toBeFalse();

    Log::shouldHaveReceived('error')
        ->withArgs(fn (string $message): bool => str_contains($message, 'не принял голос'))
        ->once();
});

test('недоступность провайдера голос не портит', function (): void {
    fakeVoicePreviewResponses(connectionFails: true);

    $voice = AudioVoice::factory()->withoutPreview()->create();

    $result = app(GenerateAudioVoicePreviews::class)->handle();

    expect($result->skipped)->toBe(1)
        ->and($result->unsupported)->toBe(0)
        ->and($voice->refresh()->preview_state)->toBe(AudioVoicePreviewState::Pending)
        ->and($voice->isAvailableForNewRequests())->toBeTrue();
});

test('голос с готовым образцом заново не снимается', function (): void {
    Http::fake();

    AudioVoice::factory()->create();

    $result = app(GenerateAudioVoicePreviews::class)->handle();

    Http::assertNothingSent();

    expect($result->ready)->toBe(0);
});

test('флаг force переснимает и готовые образцы', function (): void {
    fakeVoicePreviewResponses();

    AudioVoice::factory()->create();

    $result = app(GenerateAudioVoicePreviews::class)->handle(force: true);

    expect($result->ready)->toBe(1);
});

test('ограничение моделью снимает образцы только её голосов', function (): void {
    fakeVoicePreviewResponses();

    $chosen = AudioModel::factory()->create(['model_code' => 'fal-ai/chosen-tts']);
    $other = AudioModel::factory()->create(['model_code' => 'fal-ai/other-tts']);

    $mine = AudioVoice::factory()->for($chosen, 'audioModel')->withoutPreview()->create();
    $foreign = AudioVoice::factory()->for($other, 'audioModel')->withoutPreview()->create();

    $result = app(GenerateAudioVoicePreviews::class)->handle(modelCode: 'fal-ai/chosen-tts');

    expect($result->ready)->toBe(1)
        ->and($mine->refresh()->preview_state)->toBe(AudioVoicePreviewState::Ready)
        ->and($foreign->refresh()->preview_state)->toBe(AudioVoicePreviewState::Pending);
});

test('голос модели без поля голоса образца не получает', function (): void {
    Http::fake();

    $model = AudioModel::factory()->music()->create();
    $voice = AudioVoice::factory()->for($model, 'audioModel')->withoutPreview()->create();

    $result = app(GenerateAudioVoicePreviews::class)->handle();

    Http::assertNothingSent();

    expect($result->skipped)->toBe(1)
        ->and($voice->refresh()->preview_state)->toBe(AudioVoicePreviewState::Pending);
});

test('образец слышно в форме рядом с голосом', function (): void {
    fakeVoicePreviewResponses();

    $voice = AudioVoice::factory()->withoutPreview()->create();

    app(GenerateAudioVoicePreviews::class)->handle();

    $component = Livewire::actingAs(User::factory()->create())->test(Audios::class);
    $voices = $component->instance()->voices();

    expect($voices)->toHaveCount(1)
        ->and($voices[0]->id)->toBe($voice->id)
        ->and($voices[0]->previewUrl)->toContain('preview.mp3');
});

test('команда сообщает итог съёмки', function (): void {
    fakeVoicePreviewResponses();

    AudioVoice::factory()->withoutPreview()->create();

    $this->artisan('audio-voices:preview')
        ->expectsOutputToContain('Образцы сняты: готово 1')
        ->assertSuccessful();
});
