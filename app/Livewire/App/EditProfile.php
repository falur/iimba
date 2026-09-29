<?php

declare(strict_types=1);

namespace App\Livewire\App;

use App\Actions\Auth\UpdateProfile;
use App\Actions\Telegram\IssueLinkToken;
use App\Actions\Telegram\UnlinkTelegramAccount;
use App\Data\Auth\ProfileData;
use App\Models\TelegramAccount;
use App\Models\User;
use App\Support\MiniAppLink;
use App\Support\Seo\Seo;
use Illuminate\Contracts\Auth\Guard;
use Illuminate\Contracts\View\View;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Title;
use Livewire\Attributes\Validate;
use Livewire\Component;

#[Layout('components.layouts.app')]
#[Title('Мой профиль')]
final class EditProfile extends Component
{
    #[Validate('required|string|min:2|max:255', as: 'имя')]
    public string $name = '';

    public bool $saved = false;

    /** Ссылка на бота с одноразовым токеном; пусто — подключение уже есть. */
    public string $botLink = '';

    private User $account;

    private MiniAppLink $miniAppLink;

    public function boot(Guard $guard, MiniAppLink $miniAppLink): void
    {
        $account = $guard->user();
        abort_unless(boolean: $account instanceof User && $account->hasCompletedProfile() && ! $account->isBlocked(), code: 403);
        $this->account = $account;
        $this->miniAppLink = $miniAppLink;
    }

    public function mount(IssueLinkToken $issueLinkToken): void
    {
        $this->name = (string) $this->account->name;
        $this->refreshBotLink($issueLinkToken);
    }

    /**
     * Отключить Telegram: подключение снимается, сообщения перестают приходить.
     * Ссылка подключения выдаётся заново — она же и нужна, чтобы подключиться
     * обратно.
     */
    public function disconnectTelegram(UnlinkTelegramAccount $unlinkTelegramAccount, IssueLinkToken $issueLinkToken): void
    {
        $unlinkTelegramAccount->handle($this->account);

        $this->account = $this->account->fresh() ?? $this->account;
        $this->refreshBotLink($issueLinkToken);
    }

    /**
     * Ссылка на бота выдаётся вместе со страницей, а не по нажатию: кнопка
     * обязана открывать бота отдельной вкладкой сразу, а вкладку, открытую
     * после обращения к серверу, браузер считает всплывающим окном и закрывает.
     * Выдача гасит прежний токен этого аккаунта, поэтому действует всегда один.
     */
    private function refreshBotLink(IssueLinkToken $issueLinkToken): void
    {
        if (! $this->miniAppLink->isBotConfigured() || $this->telegramAccount() instanceof TelegramAccount) {
            $this->botLink = '';

            return;
        }

        $this->botLink = $this->miniAppLink->botStartUrl($issueLinkToken->handle($this->account));
    }

    /**
     * Подключение аккаунта к боту, если оно есть.
     */
    private function telegramAccount(): ?TelegramAccount
    {
        return $this->account->telegramAccount()->first();
    }

    public function save(UpdateProfile $updateProfile): void
    {
        $this->saved = false;
        $this->name = trim($this->name);
        $this->validate();
        $updateProfile->handle(account: $this->account, data: new ProfileData(name: $this->name));
        $this->saved = true;
        $this->dispatch('account-updated');
    }

    public function render(Seo $seo): View
    {
        $seo->make(
            title: 'Мой профиль — ИИмба',
            description: 'Настройки личного профиля ИИмбы.',
            keywords: 'профиль ИИмбы',
            robots: 'noindex,follow',
            canonical: null,
            og: null,
            twitter: null,
        );

        return view(view: 'livewire.app.edit-profile', data: [
            'email' => $this->account->email,
            'telegramEnabled' => $this->miniAppLink->isBotConfigured(),
            'telegramAccount' => $this->telegramAccount(),
        ]);
    }
}
