<?php

declare(strict_types=1);

namespace App\Http\Controllers\Editor;

use App\Actions\Image\StartImageGeneration;
use App\Data\Editor\EditorStartResultData;
use App\Data\Image\ImageGenerationRequestData;
use App\Http\Controllers\Controller;
use App\Models\User;
use App\Support\ImageGenerationRefusal;
use Illuminate\Contracts\Auth\Guard;
use Illuminate\Contracts\Routing\ResponseFactory;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Запуск генерации из редактора. Удержание, предел одновременных генераций
 * и списание по факту приходят из домена изображений: контур их не повторяет
 * и своих правил не заводит.
 */
final class StartImageGenerationController extends Controller
{
    public function __construct(
        private readonly Guard $guard,
        private readonly StartImageGeneration $startImageGeneration,
        private readonly ResponseFactory $responses,
    ) {}

    /**
     * Принятый запуск создаёт генерацию и отвечает 201; отказ ничего не создаёт,
     * поэтому приходит с 200 и причиной словами.
     */
    public function __invoke(Request $request): JsonResponse
    {
        $input = ImageGenerationRequestData::validateAndCreate($request->all());
        $result = $this->startImageGeneration->handle(user: $this->account(), request: $input);

        $started = new EditorStartResultData(
            isStarted: $result->isStarted,
            generationId: $result->generationId,
            refusalMessage: $result->isStarted ? null : ImageGenerationRefusal::message($result),
        );

        return $this->responses->json(
            data: $started,
            status: $result->isStarted ? Response::HTTP_CREATED : Response::HTTP_OK,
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
