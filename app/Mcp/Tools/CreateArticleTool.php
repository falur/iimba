<?php

declare(strict_types=1);

namespace App\Mcp\Tools;

use App\Actions\Article\DescribeArticle;
use App\Actions\Article\ReceiveArticleImage;
use App\Actions\Article\SaveArticle;
use App\Data\Article\ArticleData;
use App\Data\Article\ArticleImageSourceData;
use Illuminate\Contracts\JsonSchema\JsonSchema;
use Laravel\Mcp\Request;
use Laravel\Mcp\Response;

/**
 * Создание записки. Зовёт то же сохранение, что и административная часть,
 * поэтому правило адреса, обязательная картинка предпоказа и перенос картинок
 * из временного каталога работают одинаково с обеих точек входа.
 */
final class CreateArticleTool extends ArticleTool
{
    protected string $name = 'create_article';

    protected string $description = 'Завести новую записку. Картинка предпоказа обязательна: без неё записка не сохраняется. Адрес строится из заголовка, если не задан. Временные адреса изображений из разметки при сохранении заменяются на постоянные.';

    /**
     * @return array<string, mixed>
     */
    public function schema(JsonSchema $schema): array
    {
        return [
            'title' => $schema->string()->required()->description('Заголовок записки.'),

            'previewText' => $schema->string()->required()
                ->description('Текст предпоказа для плитки раздела, не длиннее 500 знаков.'),

            'body' => $schema->string()->required()->description('Полный текст записки разметкой Markdown.'),

            'isPublished' => $schema->boolean()
                ->description('Опубликовать записку сразу. По умолчанию она остаётся черновиком.'),

            'slug' => $schema->string()
                ->description('Адрес записки. Без него адрес строится из заголовка.'),

            'image' => $schema->object([
                'url' => $schema->string()->description('Адрес картинки в сети, только http или https.'),
                'contents' => $schema->string()->description('Содержимое файла картинки в base64.'),
                'fileName' => $schema->string()->description('Имя файла, если картинка передана содержимым.'),
            ])->required()->description('Картинка предпоказа: адрес в сети или содержимое файла.'),
        ];
    }

    public function handle(
        Request $request,
        ReceiveArticleImage $receiveArticleImage,
        SaveArticle $saveArticle,
        DescribeArticle $describeArticle,
    ): Response {
        return $this->answering(static function () use (
            $request,
            $receiveArticleImage,
            $saveArticle,
            $describeArticle,
        ): Response {
            $image = $request->get('image');

            $source = ArticleImageSourceData::validateAndCreate([
                'url' => is_array($image) ? ($image['url'] ?? null) : null,
                'contents' => is_array($image) ? ($image['contents'] ?? null) : null,
                'fileName' => is_array($image) ? ($image['fileName'] ?? null) : null,
            ]);

            $data = ArticleData::validateAndCreate([
                'title' => $request->get('title'),
                'previewText' => $request->get('previewText'),
                'body' => $request->get('body'),
                'isPublished' => $request->get('isPublished') ?? false,
                'slug' => $request->get('slug'),
                'previewImagePath' => $receiveArticleImage->handle($source),
            ]);

            return self::answerWith($describeArticle->saved($saveArticle->handle($data)));
        });
    }
}
