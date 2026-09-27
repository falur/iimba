<?php

declare(strict_types=1);

namespace App\Actions\Article;

use App\Actions\Seo\PrepareArticleMedia;
use App\Data\Article\ArticleData;
use App\Models\Article;
use App\Support\ArticleAttachments;
use Illuminate\Database\ConnectionInterface;
use Illuminate\Database\Eloquent\ModelNotFoundException;
use Illuminate\Support\Str;
use Lorisleiva\Actions\Concerns\AsAction;
use Spatie\MediaLibrary\MediaCollections\Models\Media;

/**
 * Сохранение записки — общее для административной части и инструментов MCP:
 * правило адреса, обязательная картинка предпоказа и судьба картинок текста
 * работают одинаково с обеих точек входа.
 *
 * Разметка и набор файлов меняются одной транзакцией: разойдясь, они оставили бы
 * в тексте ссылку на удалённый файл или файл, на который уже никто не ссылается.
 */
final class SaveArticle
{
    use AsAction;

    /**
     * Адрес временной картинки в разметке. Впереди адреса может стоять схема,
     * узел и путь, поэтому захватывается всё до ближайшего разделителя разметки:
     * заменяется адрес целиком, а не его хвост.
     */
    private const string ATTACHMENT_PATTERN = '#[^\s()\[\]<>"\'`]*'.ArticleAttachments::DIRECTORY.'/[A-Za-z0-9._-]+#u';

    public function __construct(
        private readonly ConnectionInterface $connection,
        private readonly BuildArticleSlug $buildArticleSlug,
        private readonly ArticleAttachments $attachments,
        private readonly PrepareArticleMedia $prepareArticleMedia,
    ) {}

    /**
     * Сохранить записку. Без записки создаётся новая, с запиской — правится она.
     *
     * @throws ArticleWithoutPreviewImageException картинки предпоказа нет ни в данных, ни у записки
     */
    public function handle(ArticleData $data, ?Article $article = null): Article
    {
        $article ??= new Article;

        $previewImagePath = $data->previewImagePath !== null && $this->attachments->exists($data->previewImagePath)
            ? $data->previewImagePath
            : null;

        if ($previewImagePath === null && ! $this->hasPreviewImage($article)) {
            throw ArticleWithoutPreviewImageException::make();
        }

        return $this->connection->transaction(function () use ($data, $article, $previewImagePath): Article {
            // Общее пространство текущих и исторических адресов занимает две
            // таблицы; блокировка сериализует выбор и запись в обеих.
            $this->connection->select('select pg_advisory_xact_lock(20260927, 1)');

            if ($article->exists) {
                $lockedArticle = Article::query()->lockForUpdate()->find($article->getKey());
                if (! $lockedArticle instanceof Article) {
                    throw new ModelNotFoundException;
                }
                $article = $lockedArticle;
            }

            $previousSlug = $article->exists ? $article->slug : null;
            $article->title = $data->title;
            $article->preview_text = $data->previewText;
            $article->body = $data->body;
            $article->seo_title = $this->optionalText($data->seoTitle);
            $article->seo_description = $this->optionalText($data->seoDescription);
            $article->seo_keywords = $this->optionalText($data->seoKeywords);
            $article->published_at = $data->isPublished ? ($article->published_at ?? now()) : null;

            if (! $article->exists) {
                // Адрес с номером записки известен только после вставки, а колонка
                // обязательна и уникальна: временное значение живёт до строки ниже.
                $article->slug = Str::uuid()->toString();
            }

            $article->save();

            $requestedSlug = $data->slug ?? ($previousSlug ?? $data->title);
            $nextSlug = $this->buildArticleSlug->uniqueFor(source: $requestedSlug, article: $article);

            if ($previousSlug !== $nextSlug) {
                $this->connection->table('article_slug_redirects')
                    ->where(column: 'article_id', operator: '=', value: $article->getKey())
                    ->where(column: 'slug', operator: '=', value: $nextSlug)
                    ->delete();

                $article->slug = $nextSlug;

                if ($previousSlug !== null) {
                    $this->connection->table('article_slug_redirects')->insert([
                        'article_id' => $article->getKey(),
                        'slug' => $previousSlug,
                        'created_at' => now(),
                    ]);
                }
            }

            if ($previewImagePath !== null) {
                $preview = $article->addMediaFromDisk(key: $previewImagePath, disk: $this->attachments->diskName())
                    ->toMediaCollection(Article::PREVIEW_COLLECTION);

                $this->prepareArticleMedia->prepareOne($preview);
            }

            $article->body = $this->moveAttachmentsToMedia(article: $article, body: $data->body);

            $article->save();

            $this->forgetUnusedBodyImages($article);

            return $article;
        });
    }

    /**
     * Есть ли у записки картинка предпоказа. У ещё не сохранённой записки
     * медиатеки нет вовсе.
     */
    private function hasPreviewImage(Article $article): bool
    {
        return $article->exists && $article->previewImage() instanceof Media;
    }

    private function optionalText(?string $value): ?string
    {
        if ($value === null) {
            return null;
        }

        $value = trim($value);

        return $value === '' ? null : $value;
    }

    /**
     * Перенести временные картинки разметки в медиатеку записки и переписать
     * их адреса на постоянные. Чужой адрес и адрес уже перенесённой картинки
     * остаются в разметке как есть.
     */
    private function moveAttachmentsToMedia(Article $article, string $body): string
    {
        preg_match_all(pattern: self::ATTACHMENT_PATTERN, subject: $body, matches: $matches);

        foreach (array_unique($matches[0]) as $address) {
            $path = $this->attachments->pathFor($address);

            if ($path === null || ! $this->attachments->exists($path)) {
                continue;
            }

            $media = $article->addMediaFromDisk(key: $path, disk: $this->attachments->diskName())
                ->toMediaCollection(Article::BODY_COLLECTION);

            $this->prepareArticleMedia->prepareOne($media);

            // В разметку уходит адрес уменьшенной копии: оригинал с телефона
            // весит мегабайты, а читателю нужна ширина колонки. Копия для текста
            // собирается без очереди, поэтому к этой строке файл обычно уже есть;
            // не собравшаяся копия оставляет в разметке адрес оригинала, а не
            // мёртвый адрес — записка хранит этот адрес навсегда.
            $body = str_replace(
                search: $address,
                replace: $media->getAvailableUrl([Article::ARTICLE_CONVERSION]),
                subject: $body,
            );
        }

        return $body;
    }

    /**
     * Убрать картинки, на которые разметка после сохранения не ссылается:
     * вынутая из текста картинка в хранилище не копится.
     *
     * Ссылка ищется по идентификатору файла медиатеки, а не по готовому адресу:
     * он стоит в каталоге и оригинала, и всех уменьшенных копий, поэтому смена
     * адреса на копию не принимает картинку за отвязавшуюся.
     */
    private function forgetUnusedBodyImages(Article $article): void
    {
        $article->load('media');

        foreach ($article->bodyImages() as $media) {
            if (! str_contains(haystack: $article->body, needle: (string) $media->uuid)) {
                $media->delete();
            }
        }

        $article->load('media');
    }
}
