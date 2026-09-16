<?php

declare(strict_types=1);

namespace App\Http\Controllers\Editor;

use App\Data\Editor\EditorGenerationData;
use App\Http\Controllers\Controller;
use App\Models\ImageGeneration;
use App\Models\User;
use Illuminate\Contracts\Auth\Guard;

/**
 * Состояние генерации: статус, причина отказа и изображения результата.
 * Панель редактора опрашивает этот адрес, пока генерация не завершится.
 * Чужая и несуществующая запись одинаково недоступны.
 */
final class ShowImageGenerationController extends Controller
{
    public function __construct(
        private readonly Guard $guard,
    ) {}

    public function __invoke(int $generationId): EditorGenerationData
    {
        $generation = ImageGeneration::query()
            ->with(['imageModel', 'media'])
            ->where(column: 'user_id', operator: '=', value: $this->account()->id)
            ->find($generationId);

        if (! $generation instanceof ImageGeneration) {
            abort(404);
        }

        return EditorGenerationData::fromGeneration($generation);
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
