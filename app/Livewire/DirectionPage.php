<?php

declare(strict_types=1);

namespace App\Livewire;

use App\Support\Seo\DirectionContent;
use Illuminate\Contracts\View\View;
use Livewire\Attributes\Layout;
use Livewire\Component;

#[Layout('components.layouts.guest')]
final class DirectionPage extends Component
{
    public string $kind;

    public function mount(string $kind, DirectionContent $directionContent): void
    {
        $directionContent->for($kind);
        $this->kind = $kind;
    }

    public function render(DirectionContent $directionContent): View
    {
        $direction = $directionContent->for($this->kind);

        $related = [];

        foreach ($directionContent->all() as $item) {
            if ($item->kind !== $this->kind) {
                $related[] = $item;
            }
        }

        return view(view: 'livewire.direction-page', data: ['direction' => $direction, 'related' => $related])->title($direction->title);
    }
}
