<?php

declare(strict_types=1);

use App\Actions\Audio\CompleteAudioGeneration;
use App\Actions\Audio\FailAudioGeneration;
use App\Actions\Audio\StartAudioGeneration;
use App\Actions\Image\CancelImageGeneration;
use App\Actions\Image\CompleteImageGeneration;
use App\Actions\Image\FailImageGeneration;
use App\Actions\Image\StartImageGeneration;
use App\Actions\System\VerifyConfiguration;
use App\Actions\Telegram\NotifyGenerationFinished;
use App\Actions\Telegram\SendBotMessage;
use App\Actions\Video\CompleteVideoGeneration;
use App\Actions\Video\FailVideoGeneration;
use App\Actions\Video\StartVideoGeneration;
use App\Data\Audio\AudioGenerationRequestData;
use App\Data\Image\ImageGenerationParameterData;
use App\Data\Image\ImageGenerationRequestData;
use App\Data\System\ConfigurationIssueData;
use App\Data\Video\VideoGenerationParameterData;
use App\Data\Video\VideoGenerationRequestData;
use App\Enums\BotMessageOutcome;
use App\Enums\ImageParameter;
use App\Enums\MediaGenerationFailureReason;
use App\Enums\MediaGenerationKind;
use App\Enums\MediaGenerationStatus;
use App\Enums\QueueName;
use App\Enums\VideoParameter;
use App\Models\AudioGeneration;
use App\Models\AudioModel;
use App\Models\AudioVoice;
use App\Models\ImageGeneration;
use App\Models\ImageModel;
use App\Models\TelegramAccount;
use App\Models\User;
use App\Models\VideoGeneration;
use App\Models\VideoModel;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Support\Facades\Config;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Facades\Storage;

beforeEach(function (): void {
    Storage::fake('s3');

    // Очередь подменяется: задача сообщения проверяется по постановке,
    // а её собственная работа — отдельным прямым вызовом.
    Queue::fake();

    Config::set('fal.key', 'test-key');
    Config::set('fal.queue_url', 'https://queue.fal.test');
    Config::set('fal.proxy', 'http://proxy.test:4888');
    Config::set('billing.media_hold_lifetime_minutes', 120);

    Config::set('telegram.bot_token', '4242:test-bot-token');
    Config::set('telegram.bot_username', 'iimba_bot');
    Config::set('telegram.api_url', 'https://telegram.test');
    Config::set('telegram.proxy', 'http://proxy.test:4888');
    Config::set('telegram.timeout', 15);

    Http::preventStrayRequests();
});

/**
 * Аккаунт с действующим подключением к боту.
 */
function messageRecipient(int $balance = 1_000_000): User
{
    $account = User::factory()->create(['balance' => $balance]);

    TelegramAccount::factory()->for($account)->create(['telegram_user_id' => 777_000_111]);

    return $account->fresh() ?? $account;
}

/**
 * Ответы провайдера по очереди генерации.
 */
function fakeMediaResponses(string $resultKey = 'images'): void
{
    Http::fake([
        'queue.fal.test/*/requests/*/status' => Http::response(['status' => 'COMPLETED']),
        'queue.fal.test/*/requests/*' => Http::response($resultKey === 'images'
            ? ['images' => [['url' => 'https://storage.fal.test/result.png']]]
            : ['video' => ['url' => 'https://storage.fal.test/result.mp4']]),
        'queue.fal.test/*' => Http::response(['request_id' => 'req-42', 'status' => 'IN_QUEUE']),
        'storage.fal.test/*' => Http::response($resultKey === 'images'
            ? imageBytes(width: 1024, height: 1024)
            : videoBytes()),
    ]);
}

/**
 * Ответы провайдера по готовой генерации аудио.
 */
function fakeAudioResponse(): void
{
    Http::fake([
        'queue.fal.test/*/requests/*/status' => Http::response(['status' => 'COMPLETED']),
        'queue.fal.test/*/requests/*' => Http::response(['audio' => ['url' => 'https://storage.fal.test/result.mp3']]),
        'queue.fal.test/*' => Http::response(['request_id' => 'req-42', 'status' => 'IN_QUEUE']),
        'storage.fal.test/*' => Http::response(audioBytes()),
    ]);
}

/**
 * Генерация изображения этого аккаунта, запрос по которой провайдер уже принял.
 */
function runningImageGenerationOf(User $account): ImageGeneration
{
    $imageModel = ImageModel::factory()->create([
        'model_code' => 'fal-ai/nano-banana-2',
        'markup_percent' => 100,
    ]);

    $result = app(StartImageGeneration::class)->handle(
        user: $account,
        request: new ImageGenerationRequestData(
            imageModelId: $imageModel->id,
            prompt: 'Кот в скафандре',
            parameters: [new ImageGenerationParameterData(name: ImageParameter::ImageSize, value: 'square_hd')],
            imagesCount: 1,
        ),
    );

    $generation = ImageGeneration::query()->findOrFail($result->generationId);
    $generation->status = MediaGenerationStatus::Running;
    $generation->provider_request_id = 'req-42';
    $generation->started_at = now();
    $generation->save();

    return $generation;
}

/**
 * Генерация видео этого аккаунта, запрос по которой провайдер уже принял.
 */
function runningVideoGenerationOf(User $account): VideoGeneration
{
    $videoModel = VideoModel::factory()->create(['markup_percent' => 100]);

    $result = app(StartVideoGeneration::class)->handle(
        user: $account,
        request: new VideoGenerationRequestData(
            videoModelId: $videoModel->id,
            prompt: 'Кот в скафандре летит над городом',
            parameters: [new VideoGenerationParameterData(name: VideoParameter::Duration, value: '5')],
        ),
    );

    $generation = VideoGeneration::query()->findOrFail($result->generationId);
    $generation->status = MediaGenerationStatus::Running;
    $generation->provider_request_id = 'req-42';
    $generation->started_at = now();
    $generation->save();

    return $generation;
}

/**
 * Генерация аудио этого аккаунта, запрос по которой провайдер уже принял.
 */
function runningAudioGenerationOf(User $account): AudioGeneration
{
    $audioModel = AudioModel::factory()->create([
        'markup_percent' => 100,
        'provider_unit_price' => 1_000_000,
    ]);
    $audioVoice = AudioVoice::factory()->for($audioModel, 'audioModel')->create();

    $result = app(StartAudioGeneration::class)->handle(
        user: $account,
        request: new AudioGenerationRequestData(
            audioModelId: $audioModel->id,
            prompt: str_repeat('а', 1000),
            audioVoiceId: $audioVoice->id,
        ),
    );

    $generation = AudioGeneration::query()->findOrFail($result->generationId);
    $generation->status = MediaGenerationStatus::Running;
    $generation->provider_request_id = 'req-42';
    $generation->started_at = now();
    $generation->save();

    return $generation;
}

/**
 * Настройки, на которые пожаловалась проверка согласованности.
 *
 * @return array<int, string>
 */
function configurationIssueSettings(): array
{
    return array_map(
        static fn (ConfigurationIssueData $issue): string => $issue->setting,
        app(VerifyConfiguration::class)->handle(),
    );
}

test('готовое изображение приходит сообщением с кнопкой на эту генерацию', function (): void {
    $account = messageRecipient();
    $generation = runningImageGenerationOf($account);

    fakeMediaResponses();

    app(CompleteImageGeneration::class)->handle($generation->id);

    expect($generation->fresh()?->status)->toBe(MediaGenerationStatus::Succeeded);

    SendBotMessage::assertPushedOn(QueueName::Default->value, 1, function (
        SendBotMessage $action,
        array $parameters,
    ) use ($generation): bool {
        [$telegramUserId, $text, $button] = $parameters;

        return $telegramUserId === 777_000_111
            && $text === 'Изображение готово.'
            && str_contains($button->url, 'to=%2Fapp%2Fimages%2F'.$generation->id);
    });
});

test('готовое видео приходит сообщением', function (): void {
    $account = messageRecipient();
    $generation = runningVideoGenerationOf($account);

    fakeMediaResponses('video');

    app(CompleteVideoGeneration::class)->handle($generation->id);

    expect($generation->fresh()?->status)->toBe(MediaGenerationStatus::Succeeded);

    SendBotMessage::assertPushedOn(QueueName::Default->value, 1, function (
        SendBotMessage $action,
        array $parameters,
    ) use ($generation): bool {
        [$telegramUserId, $text, $button] = $parameters;

        return $telegramUserId === 777_000_111
            && $text === 'Видео готово.'
            && str_contains($button->url, 'to=%2Fapp%2Fvideo%2F'.$generation->id);
    });
});

test('готовое аудио приходит сообщением с кнопкой на эту генерацию', function (): void {
    $account = messageRecipient();
    $generation = runningAudioGenerationOf($account);

    fakeAudioResponse();

    app(CompleteAudioGeneration::class)->handle($generation->id);

    expect($generation->fresh()?->status)->toBe(MediaGenerationStatus::Succeeded);

    SendBotMessage::assertPushedOn(QueueName::Default->value, 1, function (
        SendBotMessage $action,
        array $parameters,
    ) use ($generation): bool {
        [$telegramUserId, $text, $button] = $parameters;

        return $telegramUserId === 777_000_111
            && $text === 'Аудио готово.'
            && str_contains($button->url, 'to=%2Fapp%2Faudio%2F'.$generation->id);
    });
});

test('отказ изображения приходит сообщением с причиной', function (): void {
    $generation = ImageGeneration::factory()->for(messageRecipient())->create();

    app(FailImageGeneration::class)->handle(
        generationId: $generation->id,
        reason: MediaGenerationFailureReason::ProviderError,
    );

    SendBotMessage::assertPushedOn(QueueName::Default->value, 1, function (
        SendBotMessage $action,
        array $parameters,
    ): bool {
        [, $text] = $parameters;

        return $text === 'Изображение не получилось: провайдер не выполнил генерацию.';
    });
});

test('отказ видео приходит сообщением с причиной', function (): void {
    $generation = VideoGeneration::factory()->for(messageRecipient())->create();

    app(FailVideoGeneration::class)->handle(
        generationId: $generation->id,
        reason: MediaGenerationFailureReason::HoldExpired,
    );

    SendBotMessage::assertPushedOn(QueueName::Default->value, 1, function (
        SendBotMessage $action,
        array $parameters,
    ): bool {
        [, $text] = $parameters;

        return $text === 'Видео не получилось: генерация не завершилась за отведённое время.';
    });
});

test('отказ аудио приходит сообщением с причиной', function (): void {
    $generation = AudioGeneration::factory()->for(messageRecipient())->create();

    app(FailAudioGeneration::class)->handle(
        generationId: $generation->id,
        reason: MediaGenerationFailureReason::ProviderError,
    );

    SendBotMessage::assertPushedOn(QueueName::Default->value, 1, function (
        SendBotMessage $action,
        array $parameters,
    ) use ($generation): bool {
        [, $text, $button] = $parameters;

        return $text === 'Аудио не получилось: провайдер не выполнил генерацию.'
            && str_contains($button->url, 'to=%2Fapp%2Faudio%2F'.$generation->id);
    });
});

test('отменённая пользователем генерация сообщения не порождает', function (): void {
    $generation = ImageGeneration::factory()->for(messageRecipient())->create();

    app(CancelImageGeneration::class)->handle($generation->id);

    expect($generation->fresh()?->status)->toBe(MediaGenerationStatus::Cancelled);

    SendBotMessage::assertNotPushed();
});

test('аккаунт без подключения сообщения не получает', function (): void {
    $generation = ImageGeneration::factory()->for(User::factory()->create())->create();

    app(FailImageGeneration::class)->handle(
        generationId: $generation->id,
        reason: MediaGenerationFailureReason::ProviderError,
    );

    SendBotMessage::assertNotPushed();
});

test('молчащее подключение сообщения не получает', function (): void {
    $account = User::factory()->create();
    TelegramAccount::factory()->for($account)->muted()->create(['telegram_user_id' => 777_000_111]);

    $generation = ImageGeneration::factory()->for($account)->create();

    app(FailImageGeneration::class)->handle(
        generationId: $generation->id,
        reason: MediaGenerationFailureReason::ProviderError,
    );

    SendBotMessage::assertNotPushed();
});

test('незавершённая генерация сообщения не порождает', function (): void {
    $generation = ImageGeneration::factory()->for(messageRecipient())->create();

    app(NotifyGenerationFinished::class)->handle(
        kind: MediaGenerationKind::Image,
        generationId: $generation->id,
    );

    SendBotMessage::assertNotPushed();
});

test('блокировка бота помечает подключение молчащим и повтора не просит', function (): void {
    $account = messageRecipient();

    Http::fake(['telegram.test/*' => Http::response([
        'ok' => false,
        'error_code' => 403,
        'description' => 'Forbidden: bot was blocked by the user',
    ], 403)]);

    $result = app(SendBotMessage::class)->handle(telegramUserId: 777_000_111, text: 'Изображение готово.');

    expect($result?->outcome)->toBe(BotMessageOutcome::BotBlocked)
        ->and($result?->outcome->shouldRetry())->toBeFalse()
        ->and($account->fresh()?->telegramAccount?->isMuted())->toBeTrue()
        ->and($account->fresh()?->isTelegramMessageRecipient())->toBeFalse();
});

test('недоступность Telegram возвращает задачу в очередь и генерации не трогает', function (): void {
    $account = messageRecipient();
    $generation = ImageGeneration::factory()->for($account)->create([
        'status' => MediaGenerationStatus::Succeeded,
        'charged_amount' => 800,
    ]);

    Http::fake(fn (): never => throw new ConnectionException('Соединение не установлено'));

    $operationsBefore = $account->balanceOperations()->count();

    expect(fn () => app(SendBotMessage::class)->asJob(telegramUserId: 777_000_111, text: 'Изображение готово.'))
        ->toThrow(RuntimeException::class);

    expect($generation->fresh()?->status)->toBe(MediaGenerationStatus::Succeeded)
        ->and($generation->fresh()?->charged_amount)->toBe(800)
        ->and($account->fresh()?->balanceOperations()->count())->toBe($operationsBefore)
        ->and($account->fresh()?->telegramAccount?->isMuted())->toBeFalse();
});

test('задача сообщения бота живёт дольше запроса к Telegram', function (): void {
    expect(SendBotMessage::JOB_TIMEOUT_SECONDS)->toBeGreaterThan(Config::integer('telegram.timeout'));

    expect(configurationIssueSettings())->not->toContain('telegram.timeout');

    Config::set('telegram.timeout', SendBotMessage::JOB_TIMEOUT_SECONDS);

    expect(configurationIssueSettings())->toContain('telegram.timeout');
});
