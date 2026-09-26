<?php

declare(strict_types=1);

namespace App\Actions\Image;

use App\Data\ImageEditor\ImageGenerationPageData;
use App\Enums\MediaGenerationStatus;
use App\Models\ImageGeneration;
use App\Models\User;
use Lorisleiva\Actions\Concerns\AsAction;

/**
 * Страница готовых генераций пользователя для вставки на холст. Постраничность
 * курсорная: список растёт сверху новыми генерациями, и номер страницы сдвигал
 * бы уже показанное. Незавершённые и неудавшиеся генерации в список не входят:
 * вставлять на холст у них нечего.
 */
final class ListUserImageGenerations
{
    use AsAction;

    /** Сколько готовых генераций отдаётся одной страницей. */
    public const int PER_PAGE = 24;

    public function __construct(private readonly DescribeImageGeneration $describeImageGeneration) {}

    public function handle(User $user, ?string $cursor = null): ImageGenerationPageData
    {
        $page = ImageGeneration::query()
            ->with(['imageModel', 'media'])
            ->where(column: 'user_id', operator: '=', value: $user->id)
            ->where(column: 'status', operator: '=', value: MediaGenerationStatus::Succeeded)
            ->orderByDesc('id')
            ->cursorPaginate(perPage: self::PER_PAGE, cursor: $cursor);

        $generations = [];

        foreach ($page->items() as $generation) {
            $generations[] = $this->describeImageGeneration->handle($generation);
        }

        return new ImageGenerationPageData(
            generations: $generations,
            nextCursor: $page->nextCursor()?->encode(),
        );
    }
}
