<?php

declare(strict_types=1);

namespace App\Http\Controllers\Editor;

use App\Data\Editor\EditorGenerationData;
use App\Data\Editor\EditorGenerationListData;
use App\Enums\MediaGenerationStatus;
use App\Http\Controllers\Controller;
use App\Models\ImageGeneration;
use App\Models\User;
use Illuminate\Contracts\Auth\Guard;
use Illuminate\Http\Request;

/**
 * Готовые генерации обратившегося, свежие сверху, страницами по курсору.
 * Чужие записи в перечень не попадают.
 */
final class ListImageGenerationsController extends Controller
{
    /** Сколько генераций отдаётся одной страницей. */
    private const int PER_PAGE = 12;

    public function __construct(
        private readonly Guard $guard,
    ) {}

    public function __invoke(Request $request): EditorGenerationListData
    {
        $cursor = $request->query('cursor');

        $page = ImageGeneration::query()
            ->with(['imageModel', 'media'])
            ->where(column: 'user_id', operator: '=', value: $this->account()->id)
            ->where(column: 'status', operator: '=', value: MediaGenerationStatus::Succeeded)
            ->orderByDesc('id')
            ->cursorPaginate(perPage: self::PER_PAGE, cursor: is_string($cursor) ? $cursor : null);

        $generations = [];

        foreach ($page->items() as $generation) {
            if ($generation->resultImages()->isNotEmpty()) {
                $generations[] = EditorGenerationData::fromGeneration($generation);
            }
        }

        return new EditorGenerationListData(
            generations: $generations,
            nextCursor: $page->nextCursor()?->encode(),
        );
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
