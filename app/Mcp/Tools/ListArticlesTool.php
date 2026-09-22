<?php

declare(strict_types=1);

namespace App\Mcp\Tools;

use App\Actions\Article\ListArticles;
use App\Data\Article\ArticleListRequestData;
use App\Enums\ArticleState;
use Illuminate\Contracts\JsonSchema\JsonSchema;
use Laravel\Mcp\Request;
use Laravel\Mcp\Response;

/**
 * Перечень записок: и черновики, и опубликованные.
 */
final class ListArticlesTool extends ArticleTool
{
    protected string $name = 'list_articles';

    protected string $description = 'Перечень записок сайта постранично: номер, заголовок, адрес, состояние и даты. Без состояния отдаются и черновики, и опубликованные.';

    /**
     * @return array<string, mixed>
     */
    public function schema(JsonSchema $schema): array
    {
        return [
            'state' => $schema->string()
                ->enum(array_map(static fn (ArticleState $state): string => $state->value, ArticleState::cases()))
                ->description('Оставить только черновики (draft) или только опубликованные (published).'),

            'page' => $schema->integer()
                ->description('Номер страницы перечня, начиная с 1.'),
        ];
    }

    public function handle(Request $request, ListArticles $listArticles): Response
    {
        return $this->answering(static function () use ($request, $listArticles): Response {
            $data = ArticleListRequestData::validateAndCreate([
                'state' => $request->get('state'),
                'page' => $request->get('page') ?? 1,
            ]);

            return self::answerWith($listArticles->handle($data));
        });
    }
}
