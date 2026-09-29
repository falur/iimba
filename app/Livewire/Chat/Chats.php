<?php

declare(strict_types=1);

namespace App\Livewire\Chat;

use App\Actions\Chat\CreateChat;
use App\Actions\Chat\DeleteChat;
use App\Actions\Chat\ListAvailableChatModels;
use App\Actions\Chat\RenameChat;
use App\Actions\Chat\SendChatMessage;
use App\Actions\Chat\UpdateChatSettings;
use App\Data\Chat\ChatSendResultData;
use App\Data\Chat\ChatSettingsData;
use App\Enums\ChatSendRefusalReason;
use App\Models\Chat;
use App\Models\ChatMessage;
use App\Models\ChatModel;
use App\Models\User;
use App\Support\ChatStopSignal;
use App\Support\Money;
use App\Support\Seo\Seo;
use Illuminate\Config\Repository as Config;
use Illuminate\Contracts\Auth\Guard;
use Illuminate\Contracts\View\View;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Http\RedirectResponse;
use Livewire\Attributes\Async;
use Livewire\Attributes\Computed;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Renderless;
use Livewire\Attributes\Title;
use Livewire\Attributes\Validate;
use Livewire\Component;

/**
 * Раздел чатов: слева список переписок пользователя, справа открытый чат
 * или пустое состояние. Пользователь видит только свои чаты.
 */
#[Layout('components.layouts.app')]
#[Title('Чаты')]
final class Chats extends Component
{
    /** Запас ко времени выполнения сверх таймаута провайдера, секунд. */
    private const int TIME_LIMIT_RESERVE_SECONDS = 30;

    /** Открытый чат; `null` — открыт список без переписки. */
    public ?int $chatId = null;

    /** Модель, выбранная в окне создания чата. */
    public ?int $newChatModelId = null;

    #[Validate('required|string|min:1|max:60', as: 'название')]
    public string $title = '';

    #[Validate('required|integer', as: 'модель')]
    public ?int $settingsChatModelId = null;

    #[Validate('required|integer|min:0|max:20', as: 'глубина контекста')]
    public int $settingsContextDepth = Chat::DEFAULT_CONTEXT_DEPTH;

    public bool $showCreation = false;

    public bool $showRenaming = false;

    public bool $showSettings = false;

    public bool $showComposer = false;

    #[Validate('required|string|min:1|max:20000', as: 'сообщение')]
    public string $draft = '';

    /**
     * Отправленный вопрос, ответ на который ещё генерируется. Он показан
     * в переписке сразу, до того как запрос уйдёт провайдеру.
     */
    #[Validate('required|string|min:1|max:20000', as: 'сообщение')]
    public string $pendingQuestion = '';

    /** Идёт ли сейчас генерация ответа: пока идёт, доступна остановка. */
    public bool $isGenerating = false;

    private Guard $guard;

    /**
     * Зависимости приходят на каждом запросе: у Livewire-компонента конструктора нет.
     */
    public function boot(Guard $guard): void
    {
        $this->guard = $guard;
    }

    /**
     * Чужой чат не открывается: для пользователя его не существует.
     */
    public function mount(?Chat $chat = null): void
    {
        if (! $chat instanceof Chat) {
            return;
        }

        if (! $chat->belongsToUser($this->account())) {
            abort(404);
        }

        $this->chatId = $chat->id;
        $this->title = $chat->title;
        $this->settingsChatModelId = $chat->chat_model_id;
        $this->settingsContextDepth = $chat->context_depth;
    }

    /**
     * Чаты пользователя: свежие сверху, ещё не начатые — по времени создания.
     *
     * @return Collection<int, Chat>
     */
    #[Computed]
    public function chats(): Collection
    {
        return Chat::query()
            ->with('chatModel')
            ->where(column: 'user_id', operator: '=', value: $this->account()->id)
            ->orderByRaw('COALESCE(last_message_at, created_at) DESC')
            ->orderByDesc('id')
            ->get();
    }

    #[Computed]
    public function selectedChat(): ?Chat
    {
        if ($this->chatId === null) {
            return null;
        }

        return Chat::query()
            ->with('chatModel')
            ->where(column: 'user_id', operator: '=', value: $this->account()->id)
            ->find($this->chatId);
    }

    /**
     * Переписка открытого чата.
     *
     * @return Collection<int, ChatMessage>
     */
    #[Computed]
    public function messages(): Collection
    {
        $chat = $this->selectedChat();

        if (! $chat instanceof Chat) {
            return new Collection;
        }

        return $chat->messages()->with('chatModel')->orderBy('id')->get();
    }

    /**
     * Можно ли отправить сообщение: модель чата должна быть доступна.
     */
    #[Computed]
    public function canSendMessages(): bool
    {
        $chat = $this->selectedChat();

        return $chat instanceof Chat && $chat->chatModel->isAvailableForNewRequests();
    }

    public function openCreation(): void
    {
        $this->newChatModelId = null;
        $this->showCreation = true;
    }

    public function createChat(CreateChat $createChat): ?RedirectResponse
    {
        $chatModel = ChatModel::query()->find($this->newChatModelId);

        if (! $chatModel instanceof ChatModel || ! $chatModel->isAvailableForNewRequests()) {
            $this->addError(name: 'newChatModelId', message: 'Выберите доступную модель.');

            return null;
        }

        $chat = $createChat->handle(user: $this->account(), chatModel: $chatModel);

        return redirect()->route(route: 'chats.show', parameters: ['chat' => $chat->id]);
    }

    public function openRenaming(): void
    {
        $chat = $this->requireChat();

        $this->title = $chat->title;
        $this->showRenaming = true;
    }

    public function renameChat(RenameChat $renameChat): void
    {
        $chat = $this->requireChat();

        $this->validateOnly('title');

        $renameChat->handle(chat: $chat, title: $this->title);

        $this->showRenaming = false;
        unset($this->chats, $this->selectedChat);
    }

    public function openSettings(): void
    {
        $chat = $this->requireChat();

        $this->settingsChatModelId = $chat->chat_model_id;
        $this->settingsContextDepth = $chat->context_depth;
        $this->showSettings = true;
    }

    public function saveSettings(UpdateChatSettings $updateChatSettings): void
    {
        $chat = $this->requireChat();

        $this->validateOnly('settingsChatModelId');
        $this->validateOnly('settingsContextDepth');

        $chatModel = ChatModel::query()->find($this->settingsChatModelId);

        if (! $chatModel instanceof ChatModel || ! $chatModel->isAvailableForNewRequests()) {
            $this->addError(name: 'settingsChatModelId', message: 'Выберите доступную модель.');

            return;
        }

        $updateChatSettings->handle(chat: $chat, data: new ChatSettingsData(
            chatModelId: $chatModel->id,
            contextDepth: $this->settingsContextDepth,
        ));

        $this->showSettings = false;
        unset($this->chats, $this->selectedChat, $this->canSendMessages);
    }

    public function saveContextDepth(UpdateChatSettings $updateChatSettings): void
    {
        $chat = $this->requireChat();

        $this->validateOnly('settingsContextDepth');

        $updateChatSettings->handle(chat: $chat, data: new ChatSettingsData(
            chatModelId: $chat->chat_model_id,
            contextDepth: $this->settingsContextDepth,
        ));

        unset($this->selectedChat);
    }

    public function deleteChat(DeleteChat $deleteChat): RedirectResponse
    {
        $deleteChat->handle($this->requireChat());

        return redirect()->route('chats.index');
    }

    /**
     * Первый шаг отправки: вопрос переезжает из поля ввода в переписку,
     * включается состояние генерации, и следом браузер вызывает второй шаг.
     *
     * Шага два потому, что разметку компонента Livewire перерисовывает только
     * по завершении действия: выполни запрос к провайдеру то же действие,
     * пользователь не увидел бы ни своего вопроса, ни признака работы, пока
     * ответ не будет получен целиком.
     */
    public function sendMessage(): void
    {
        $this->requireChat();

        $this->validateOnly('draft');

        $this->showComposer = false;
        $this->pendingQuestion = $this->draft;
        $this->draft = '';
        $this->isGenerating = true;

        $this->js('$wire.generateAnswer()');
    }

    /**
     * Второй шаг отправки: запрос к провайдеру и расчёт. Ответ приходит потоком
     * и выводится по мере генерации, поэтому запросу нужно столько же времени,
     * сколько отведено провайдеру.
     */
    public function generateAnswer(SendChatMessage $sendChatMessage, Config $config): void
    {
        $chat = $this->requireChat();

        $this->validateOnly('pendingQuestion');

        $text = $this->pendingQuestion;

        set_time_limit($config->integer('openrouter.timeouts.stream') + self::TIME_LIMIT_RESERVE_SECONDS);

        $result = $sendChatMessage->handle(chat: $chat, text: $text, onChunk: function (string $chunk): void {
            $this->stream(to: 'answer', content: $chunk);
        });

        $this->pendingQuestion = '';
        $this->isGenerating = false;
        $this->dispatch('account-updated');

        unset($this->chats, $this->selectedChat, $this->messages, $this->canSendMessages);

        if (! $result->isSent) {
            $this->draft = $text;
            $this->addError(name: 'draft', message: $this->refusalMessage($result));
        }
    }

    /**
     * Остановка генерации: короткий запрос ставит флаг, а цикл чтения потока
     * проверяет его между фрагментами ответа.
     *
     * Запрос обязан уйти немедленно: пока `sendMessage` читает поток, обычное
     * действие компонента ждало бы его завершения в очереди Livewire и флаг
     * попал бы в хранилище уже после конца ответа. Ответ не перерисовывает
     * страницу: разметка потокового ответа принадлежит запросу `sendMessage`.
     *
     * Черновик очищается и здесь. Два параллельных запроса возвращают снимок
     * компонента независимо, и порядок ответов не гарантирован: остановка
     * уходит со снимком, снятым до отправки, где текст ещё лежит в поле ввода.
     * Приди её ответ последним — отправленный текст вернулся бы в поле, и его
     * легко отправить и оплатить второй раз.
     */
    #[Async]
    #[Renderless]
    public function stopGeneration(ChatStopSignal $stopSignal): void
    {
        $stopSignal->request($this->requireChat()->id);

        $this->draft = '';
    }

    /**
     * Причина отказа словами пользователя: что произошло и что с этим делать.
     */
    private function refusalMessage(ChatSendResultData $result): string
    {
        return match ($result->refusalReason) {
            ChatSendRefusalReason::ModelUnavailable => 'Модель чата больше не принимает запросы. Выберите другую в настройках чата.',
            ChatSendRefusalReason::ContextOverflow => sprintf(
                'Запрос с контекстом не помещается в окно модели: примерно %d токенов при пределе %d. Уменьшите глубину контекста или сократите сообщение.',
                $result->promptEstimate,
                $result->contextLength,
            ),
            ChatSendRefusalReason::InsufficientFunds => sprintf(
                'Не хватает %s на балансе. Пополните баланс и повторите отправку.',
                Money::format($result->shortfallAmount),
            ),
            null => 'Сообщение не отправлено. Попробуйте ещё раз.',
        };
    }

    public function render(ListAvailableChatModels $listAvailableChatModels, Seo $seo): View
    {
        $seo->make(
            title: 'Чаты — ИИмба',
            description: 'Чаты с языковыми моделями в кабинете ИИмбы.',
            keywords: 'чаты ИИмбы',
            robots: 'noindex,follow',
            canonical: null,
            og: null,
            twitter: null,
        );

        return view(view: 'livewire.chat.chats', data: [
            'models' => $listAvailableChatModels->handle(),
        ]);
    }

    /**
     * Открытый чат или отказ: действие над чужим и несуществующим чатом
     * одинаково недоступно.
     */
    private function requireChat(): Chat
    {
        $chat = $this->selectedChat();

        if (! $chat instanceof Chat) {
            abort(404);
        }

        return $chat;
    }

    private function account(): User
    {
        $account = $this->guard->user();

        if (! $account instanceof User) {
            abort(403);
        }

        return $account;
    }
}
