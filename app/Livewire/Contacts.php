<?php

declare(strict_types=1);

namespace App\Livewire;

use Illuminate\Contracts\View\View;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Title;
use Livewire\Component;

/**
 * Публичная страница с реквизитами Исполнителя и каналом обращений.
 * Те же сведения указаны в пункте 1.1 оферты; страница нужна,
 * чтобы они были доступны и без чтения договора.
 */
#[Layout('components.layouts.guest')]
#[Title('Контакты и реквизиты')]
final class Contacts extends Component
{
    public function render(): View
    {
        return view('livewire.contacts');
    }
}
