<?php

declare(strict_types=1);

namespace App\Livewire;

use App\Support\Seo\DirectionContent;
use Illuminate\Contracts\View\View;
use Livewire\Attributes\Layout;
use Livewire\Component;

#[Layout('components.layouts.guest')]
final class DirectionsPage extends Component
{
    public function render(DirectionContent $directionContent): View
    {
        return view(view: 'livewire.directions-page', data: [
            'directions' => $directionContent->all(),
        ])->title('Возможности');
    }
}
