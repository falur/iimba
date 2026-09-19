<?php

declare(strict_types=1);

namespace App\Mcp\Tools;

use App\Actions\Article\ReceiveArticleImage;
use App\Data\Article\ArticleImageSourceData;
use App\Data\Article\ArticleImageUploadedData;
use App\Support\ArticleAttachments;
use Illuminate\Contracts\JsonSchema\JsonSchema;
use Laravel\Mcp\Request;
use Laravel\Mcp\Response;

/**
 * Загрузка изображения для вставки в разметку записки. Файл кладётся
 * во временный каталог: постоянный адрес он получит при сохранении записки.
 */
final class UploadArticleImageTool extends ArticleTool
{
    protected string $name = 'upload_article_image';

    protected string $description = 'Принять изображение и вернуть временный адрес для вставки в разметку записки. Изображение передаётся адресом в сети или содержимым файла в base64. Допустимы png, jpeg, webp и gif не больше 10 МБ. Постоянный адрес изображение получит при сохранении записки.';

    /**
     * @return array<string, mixed>
     */
    public function schema(JsonSchema $schema): array
    {
        return [
            'url' => $schema->string()->description('Адрес изображения в сети, только http или https.'),
            'contents' => $schema->string()->description('Содержимое файла изображения в base64.'),
            'fileName' => $schema->string()->description('Имя файла, если изображение передано содержимым.'),
        ];
    }

    public function handle(
        Request $request,
        ReceiveArticleImage $receiveArticleImage,
        ArticleAttachments $attachments,
    ): Response {
        return $this->answering(static function () use ($request, $receiveArticleImage, $attachments): Response {
            $source = ArticleImageSourceData::validateAndCreate([
                'url' => $request->get('url'),
                'contents' => $request->get('contents'),
                'fileName' => $request->get('fileName'),
            ]);

            $path = $receiveArticleImage->handle($source);

            return self::answerWith(new ArticleImageUploadedData(url: $attachments->url($path)));
        });
    }
}
