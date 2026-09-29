<?php

declare(strict_types=1);

namespace App\Livewire\Auth;

use App\Actions\Auth\CompleteProfile;
use App\Data\Auth\ProfileData;
use App\Models\User;
use App\Support\MiniAppSession;
use App\Support\Seo\Seo;
use Illuminate\Contracts\Auth\Guard;
use Illuminate\Contracts\View\View;
use Illuminate\Http\RedirectResponse;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Title;
use Livewire\Attributes\Validate;
use Livewire\Component;

/**
 * Шаг профиля: имя и два обязательных подтверждения. Пока он не пройден,
 * разделы сервиса закрыты.
 */
#[Layout('components.layouts.guest')]
#[Title('Профиль')]
final class Profile extends Component
{
    #[Validate('required|string|min:2|max:255', as: 'имя')]
    public string $name = '';

    #[Validate('accepted', as: 'согласие на обработку персональных данных')]
    public bool $personalDataAccepted = false;

    #[Validate('accepted', as: 'принятие условий использования')]
    public bool $termsAccepted = false;

    private Guard $guard;

    private MiniAppSession $miniAppSession;

    /**
     * Зависимости приходят на каждом запросе: у Livewire-компонента конструктора нет.
     */
    public function boot(Guard $guard, MiniAppSession $miniAppSession): void
    {
        $this->guard = $guard;
        $this->miniAppSession = $miniAppSession;
    }

    /**
     * Заполнившему профиль этот шаг не нужен.
     */
    public function mount(): ?RedirectResponse
    {
        $user = $this->guard->user();

        if ($user instanceof User && $user->hasCompletedProfile()) {
            return redirect()->route('app');
        }

        $this->name = $user instanceof User ? (string) $user->name : '';

        if ($this->name === '' && $user instanceof User) {
            $this->name = $this->nameFromTelegram($user) ?? '';
        }

        return null;
    }

    /**
     * Имя из подключённого Telegram. Предзаполняется только в сеансе
     * встроенного приложения: пришедший на сайт обычным путём своё имя
     * из Telegram здесь не ждёт. Поле остаётся редактируемым, а согласия
     * человек отмечает сам.
     */
    private function nameFromTelegram(User $user): ?string
    {
        if (! $this->miniAppSession->isActive()) {
            return null;
        }

        return $user->telegramAccount?->displayName();
    }

    public function save(CompleteProfile $completeProfile): RedirectResponse
    {
        $this->validate();

        $user = $this->guard->user();

        if (! $user instanceof User) {
            return redirect()->route('login');
        }

        $completeProfile->handle(account: $user, data: new ProfileData(name: $this->name));

        return redirect()->route('app');
    }

    public function render(Seo $seo): View
    {
        $seo->make(
            title: 'Профиль — ИИмба',
            description: 'Настройки профиля ИИмбы.',
            keywords: 'профиль ИИмбы',
            robots: 'noindex,follow',
            canonical: null,
            og: null,
            twitter: null,
        );

        return view('livewire.auth.profile');
    }
}
