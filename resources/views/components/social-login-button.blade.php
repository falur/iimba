@props(['provider'])

@php
    /** Фирменный цвет соцсети перебивает палитру кнопки: у TallStackUI таких оттенков нет. */
    $brand = match ($provider) {
        \App\Enums\SocialProvider::Yandex => 'bg-brand-yandex! hover:bg-brand-yandex-dark! focus:bg-brand-yandex-dark! dark:bg-brand-yandex! dark:hover:bg-brand-yandex-dark! ring-brand-yandex!',
        \App\Enums\SocialProvider::VkId => 'bg-brand-vk! hover:bg-brand-vk-dark! focus:bg-brand-vk-dark! dark:bg-brand-vk! dark:hover:bg-brand-vk-dark! ring-brand-vk!',
        \App\Enums\SocialProvider::OkRu => 'bg-brand-ok! hover:bg-brand-ok-dark! focus:bg-brand-ok-dark! dark:bg-brand-ok! dark:hover:bg-brand-ok-dark! ring-brand-ok!',
        \App\Enums\SocialProvider::MailRu => 'bg-brand-mail! hover:bg-brand-mail-dark! focus:bg-brand-mail-dark! dark:bg-brand-mail! dark:hover:bg-brand-mail-dark! ring-brand-mail!',
    };
@endphp

<x-button
    :href="route('auth.social.redirect', $provider)"
    round="xl"
    :class="'w-full gap-x-3 border-transparent! text-white! dark:text-white! shadow-sm hover:shadow-md '.$brand"
>
    <x-slot:left>
        <x-icons.social :provider="$provider" />
    </x-slot:left>

    Войти через {{ $provider->title() }}
</x-button>
