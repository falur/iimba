<?php

declare(strict_types=1);

namespace App\Actions\Chat;

use App\Actions\Billing\HoldFunds;
use App\Actions\Billing\ReleaseHold;
use App\Actions\Billing\SettleHold;
use App\Data\Chat\ChatSendResultData;
use App\Data\Provider\ChatCompletionChunkData;
use App\Data\Provider\ChatCompletionMessageData;
use App\Data\Provider\ChatCompletionRequestData;
use App\Data\Provider\ChatCompletionResultData;
use App\Enums\ChatMessageRole;
use App\Enums\ChatMessageStatus;
use App\Integrations\Contracts\ChatProvider;
use App\Models\BalanceOperation;
use App\Models\Chat;
use App\Models\ChatMessage;
use App\Models\ChatModel;
use App\Models\User;
use App\Support\ApplicationSettings;
use App\Support\ChatPricing;
use App\Support\ChatStopSignal;
use Closure;
use Illuminate\Config\Repository as Config;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Support\Str;
use Lorisleiva\Actions\Concerns\AsAction;

/**
 * Отправка сообщения в чат: сбор контекста, проверка окна контекста, удержание
 * средств, потоковый запрос к провайдеру и расчёт по факту. Удержание считается
 * по оценке входящих токенов, а списание — по числу токенов, которое вернул
 * провайдер, и по ценам каталога на момент запроса.
 */
final class SendChatMessage
{
    use AsAction;

    public function __construct(
        private readonly ChatProvider $chatProvider,
        private readonly HoldFunds $holdFunds,
        private readonly SettleHold $settleHold,
        private readonly ReleaseHold $releaseHold,
        private readonly ApplicationSettings $settings,
        private readonly ChatStopSignal $stopSignal,
        private readonly Config $config,
    ) {}

    /**
     * @param  Closure(string): void  $onChunk  вызывается на каждый пришедший фрагмент ответа
     */
    public function handle(Chat $chat, string $text, Closure $onChunk): ChatSendResultData
    {
        $chatModel = $chat->chatModel;

        if (! $chatModel->isAvailableForNewRequests()) {
            return ChatSendResultData::modelUnavailable();
        }

        $context = $this->contextMessages($chat);
        $promptEstimate = $this->estimatePromptTokens(context: $context, text: $text);

        if ($promptEstimate > $chatModel->context_length) {
            return ChatSendResultData::contextOverflow(promptEstimate: $promptEstimate, contextLength: $chatModel->context_length);
        }

        $markupPercent = $chatModel->markupPercent($this->settings->defaultMarkupPercent());
        $user = $chat->user;

        $holdResult = $this->holdFunds->handle(
            user: $user,
            amount: ChatPricing::holdAmount(
                promptEstimate: $promptEstimate,
                inputPricePerMillionTokens: $chatModel->input_price_per_million_tokens,
                markupPercent: $markupPercent,
                surchargeKopecks: $this->config->integer('billing.chat_hold_surcharge_kopecks'),
            ),
            idempotencyKey: 'chat:'.$chat->id.':hold:'.Str::uuid()->toString(),
            expiresAt: now()->addMinutes($this->config->integer('billing.chat_hold_lifetime_minutes')),
        );

        if (! $holdResult->isHeld) {
            return ChatSendResultData::insufficientFunds($holdResult->shortfallAmount);
        }

        $this->storeQuestion(chat: $chat, text: $text);
        $answer = $this->storeAnswer(chat: $chat, chatModel: $chatModel);

        $hold = BalanceOperation::query()->find($holdResult->operationId);

        if ($hold instanceof BalanceOperation) {
            $hold->subject()->associate($answer);
            $hold->save();
        }

        $this->stopSignal->forget($chat->id);

        $completion = $this->chatProvider->streamChatCompletion(
            request: new ChatCompletionRequestData(
                modelCode: $chatModel->model_code,
                messages: $this->providerMessages(context: $context, text: $text),
            ),
            onChunk: function (ChatCompletionChunkData $chunk) use ($onChunk, $chat): bool {
                $onChunk($chunk->text);

                return ! $this->stopSignal->isRequested($chat->id);
            },
        );

        $this->stopSignal->forget($chat->id);

        return $this->settle(user: $user, answer: $answer, hold: $hold, completion: $completion, chatModel: $chatModel, markupPercent: $markupPercent);
    }

    /**
     * Сообщения, которые уходят в запрос вместе с новым. Ответ, завершившийся
     * ошибкой без единого полученного токена, в контекст не попадает.
     *
     * @return Collection<int, ChatMessage>
     */
    private function contextMessages(Chat $chat): Collection
    {
        if ($chat->context_depth === 0) {
            return new Collection;
        }

        return $chat->messages()
            ->orderByDesc('id')
            ->limit($chat->context_depth)
            ->get()
            ->filter(static fn (ChatMessage $message): bool => $message->belongsInContext())
            ->sortBy('id')
            ->values();
    }

    /**
     * @param  Collection<int, ChatMessage>  $context
     */
    private function estimatePromptTokens(Collection $context, string $text): int
    {
        return $context->reduce(
            callback: static fn (int $tokens, ChatMessage $message): int => $tokens + ChatPricing::estimateTokens($message->content),
            initial: 0,
        ) + ChatPricing::estimateTokens($text);
    }

    /**
     * @param  Collection<int, ChatMessage>  $context
     * @return array<int, ChatCompletionMessageData>
     */
    private function providerMessages(Collection $context, string $text): array
    {
        $messages = $context
            ->map(static fn (ChatMessage $message): ChatCompletionMessageData => new ChatCompletionMessageData(
                role: $message->role,
                content: $message->content,
            ))
            ->all();

        $messages[] = new ChatCompletionMessageData(role: ChatMessageRole::User, content: $text);

        return array_values($messages);
    }

    /**
     * Сообщение пользователя. Из его начала складывается название нового чата,
     * пока пользователь не переименовал чат сам.
     */
    private function storeQuestion(Chat $chat, string $text): ChatMessage
    {
        $question = new ChatMessage;
        $question->chat_id = $chat->id;
        $question->role = ChatMessageRole::User;
        $question->content = $text;
        $question->status = ChatMessageStatus::Completed;
        $question->save();

        if ($chat->hasAutomaticTitle()) {
            $chat->title = Str::limit(value: trim($text), limit: Chat::TITLE_LENGTH, end: '');
        }

        $chat->last_message_at = now();
        $chat->save();

        return $question;
    }

    /**
     * Пустой ответ создаётся до запроса: он собирает приходящий текст и остаётся
     * помеченным ошибкой, если поток вообще не дойдёт до конца.
     */
    private function storeAnswer(Chat $chat, ChatModel $chatModel): ChatMessage
    {
        $answer = new ChatMessage;
        $answer->chat_id = $chat->id;
        $answer->role = ChatMessageRole::Assistant;
        $answer->content = '';
        $answer->chat_model_id = $chatModel->id;
        $answer->status = ChatMessageStatus::Failed;
        $answer->save();

        return $answer;
    }

    /**
     * Завершение ответа и расчёт. Списывается фактическая стоимость, а удержание
     * возвращается — одной неделимой операцией. Если провайдер не прислал расход
     * токенов, списывать нечего: удержание возвращается целиком.
     */
    private function settle(
        User $user,
        ChatMessage $answer,
        ?BalanceOperation $hold,
        ChatCompletionResultData $completion,
        ChatModel $chatModel,
        int $markupPercent,
    ): ChatSendResultData {
        $answer->content = $completion->content;
        $answer->status = $completion->status;
        $answer->provider_generation_id = $completion->providerGenerationId;

        $chargedAmount = 0;
        $providerCost = 0;

        if ($completion->status->isChargeable() && $completion->hasTokenUsage()) {
            $costThousandths = ChatPricing::costThousandths(
                promptTokens: (int) $completion->promptTokens,
                completionTokens: (int) $completion->completionTokens,
                inputPricePerMillionTokens: $chatModel->input_price_per_million_tokens,
                outputPricePerMillionTokens: $chatModel->output_price_per_million_tokens,
            );

            $providerCost = ChatPricing::providerCost($costThousandths);
            $chargedAmount = ChatPricing::chargedAmount(costThousandths: $costThousandths, markupPercent: $markupPercent);

            $answer->prompt_tokens = $completion->promptTokens;
            $answer->completion_tokens = $completion->completionTokens;
            $answer->provider_cost = $providerCost;
            $answer->charged_amount = $chargedAmount;
        }

        $answer->save();

        if ($chargedAmount > 0) {
            $this->settleHold->handle(
                user: $user,
                hold: $hold,
                chargedAmount: $chargedAmount,
                providerCost: $providerCost,
                idempotencyKey: 'chat-message:'.$answer->id.':settle',
                subject: $answer,
            );
        } elseif ($hold instanceof BalanceOperation) {
            $this->releaseHold->handle(hold: $hold, idempotencyKey: 'chat-message:'.$answer->id.':release');
        }

        return ChatSendResultData::sent(answerMessageId: $answer->id, answerStatus: $completion->status, chargedAmount: $chargedAmount);
    }
}
