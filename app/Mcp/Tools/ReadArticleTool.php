<?php

declare(strict_types=1);

namespace App\Mcp\Tools;

use App\Actions\Article\DescribeArticle;
use App\Actions\Article\FindArticle;
use App\Data\Article\ArticleReferenceData;
use Illuminate\Contracts\JsonSchema\JsonSchema;
use Laravel\Mcp\Request;
use Laravel\Mcp\Response;

/**
 * Чтение записки целиком: все её поля и адрес картинки предпоказа.
 */
final class ReadArticleTool extends ArticleTool
{
    protected string $name = 'read_article';

    protected string $description = 'Записка целиком по номеру или адресу, включая сохранённые seoTitle, seoDescription и seoKeywords; пустые значения возвращаются как NULL. Проверь SEO-поля через read_article перед публикацией.';

    /**
     * @return array<string, mixed>
     */
    public function schema(JsonSchema $schema): array
    {
        return [
            'id' => $schema->integer()->description('Номер записки.'),
            'slug' => $schema->string()->description('Адрес записки, если номер неизвестен.'),
        ];
    }

    public function handle(Request $request, FindArticle $findArticle, DescribeArticle $describeArticle): Response
    {
        return $this->answering(static function () use ($request, $findArticle, $describeArticle): Response {
            $reference = ArticleReferenceData::validateAndCreate([
                'id' => $request->get('id'),
                'slug' => $request->get('slug'),
            ]);

            return self::answerWith($describeArticle->handle($findArticle->handle($reference)));
        });
    }
}
