<?php

declare(strict_types=1);

namespace App\Mcp\Tools;

use App\Actions\Article\DescribeArticle;
use App\Actions\Article\FindArticle;
use App\Actions\Article\ReceiveArticleImage;
use App\Actions\Article\SaveArticle;
use App\Data\Article\ArticleData;
use App\Data\Article\ArticleImageSourceData;
use App\Data\Article\ArticleReferenceData;
use Illuminate\Contracts\JsonSchema\JsonSchema;
use Laravel\Mcp\Request;
use Laravel\Mcp\Response;

/**
 * Изменение записки, в том числе публикация и снятие с публикации.
 * Неназванные поля остаются прежними: их значения берутся из самой записки.
 */
final class UpdateArticleTool extends ArticleTool
{
    protected string $name = 'update_article';

    protected string $description = 'Изменить записку по номеру или адресу. Передавать нужно только изменяемые поля: остальные остаются прежними. Признаком публикации записка публикуется и снимается с публикации.';

    /**
     * @return array<string, mixed>
     */
    public function schema(JsonSchema $schema): array
    {
        return [
            'id' => $schema->integer()->description('Номер записки.'),
            'slug' => $schema->string()->description('Адрес записки, если номер неизвестен.'),

            'title' => $schema->string()->description('Новый заголовок.'),
            'previewText' => $schema->string()->description('Новый текст предпоказа, не длиннее 500 знаков.'),
            'body' => $schema->string()->description('Новый полный текст разметкой Markdown.'),
            'isPublished' => $schema->boolean()->description('Опубликовать записку или снять её с публикации.'),
            'newSlug' => $schema->string()->description('Новый адрес записки.'),

            'image' => $schema->object([
                'url' => $schema->string()->description('Адрес картинки в сети, только http или https.'),
                'contents' => $schema->string()->description('Содержимое файла картинки в base64.'),
                'fileName' => $schema->string()->description('Имя файла, если картинка передана содержимым.'),
            ])->description('Новая картинка предпоказа. Без неё остаётся прежняя.'),
        ];
    }

    public function handle(
        Request $request,
        FindArticle $findArticle,
        ReceiveArticleImage $receiveArticleImage,
        SaveArticle $saveArticle,
        DescribeArticle $describeArticle,
    ): Response {
        return $this->answering(static function () use (
            $request,
            $findArticle,
            $receiveArticleImage,
            $saveArticle,
            $describeArticle,
        ): Response {
            $article = $findArticle->handle(ArticleReferenceData::validateAndCreate([
                'id' => $request->get('id'),
                'slug' => $request->get('slug'),
            ]));

            $data = ArticleData::validateAndCreate([
                'title' => $request->get('title') ?? $article->title,
                'previewText' => $request->get('previewText') ?? $article->preview_text,
                'body' => $request->get('body') ?? $article->body,
                'isPublished' => $request->get('isPublished') ?? $article->isPublished(),
                'slug' => $request->get('newSlug') ?? $article->slug,
                'previewImagePath' => self::previewImagePath(request: $request, receiveArticleImage: $receiveArticleImage),
            ]);

            return self::answerWith($describeArticle->saved($saveArticle->handle(data: $data, article: $article)));
        });
    }

    /**
     * Путь новой картинки предпоказа во временном каталоге. Без переданной
     * картинки у записки остаётся прежняя.
     */
    private static function previewImagePath(Request $request, ReceiveArticleImage $receiveArticleImage): ?string
    {
        $image = $request->get('image');

        if (! is_array($image) || $image === []) {
            return null;
        }

        return $receiveArticleImage->handle(ArticleImageSourceData::validateAndCreate([
            'url' => $image['url'] ?? null,
            'contents' => $image['contents'] ?? null,
            'fileName' => $image['fileName'] ?? null,
        ]));
    }
}
