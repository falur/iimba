{{-- Кнопка установки приложения на устройство. Видна только там, где браузер
     сам предложил установку событием `beforeinstallprompt`: в остальных
     браузерах, в уже установленном приложении и до прихода события её нет.
     Подпись открывается с `lg`, как подпись «Баланс:» рядом; ниже остаётся
     одна иконка с доступным именем. --}}
<div
    x-data="iimbaInstallButton()"
    x-show="available"
    x-cloak
    {{ $attributes->merge(['class' => 'shrink-0']) }}
>
    <x-button
        x-on:click="install()"
        aria-label="Установить приложение"
        title="Установить приложение"
        icon="arrow-down-tray"
        color="indigo"
        sm
        class="h-9! min-h-9! shrink-0 gap-1! rounded-xl! px-2! py-0! text-xs! font-semibold! sm:px-3! sm:text-sm!"
    ><span class="hidden lg:inline">Установить</span></x-button>
</div>
