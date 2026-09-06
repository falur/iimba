<?php

declare(strict_types=1);

namespace App\Livewire\App;

use App\Enums\BalanceOperationType;
use App\Models\ChatMessage;
use App\Models\ImageGeneration;
use App\Models\User;
use Illuminate\Contracts\Auth\Guard;
use Illuminate\Contracts\View\View;
use Illuminate\Database\Eloquent\Relations\MorphTo;
use Illuminate\Database\Eloquent\Relations\Relation;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Title;
use Livewire\Component;
use Livewire\WithPagination;

#[Layout('components.layouts.app')]
#[Title('История транзакций')]
final class Transactions extends Component
{
    use WithPagination;

    public function render(Guard $guard): View
    {
        $account = $guard->user();
        abort_unless(boolean: $account instanceof User && $account->hasCompletedProfile() && ! $account->isBlocked(), code: 403);

        $operations = $account->balanceOperations()
            ->whereIn(column: 'type', values: array_filter(array: BalanceOperationType::cases(), callback: fn (BalanceOperationType $type): bool => $type->isVisibleToUser()))
            ->with(['subject' => function (Relation $subject): void {
                if ($subject instanceof MorphTo) {
                    $subject->morphWith([ChatMessage::class => ['chat'], ImageGeneration::class => []]);
                }
            }])
            ->orderByDesc('created_at')
            ->orderByDesc('id')
            ->paginate(20);

        return view(view: 'livewire.app.transactions', data: [
            'operations' => $operations,
            'accountId' => $account->id,
        ]);
    }
}
