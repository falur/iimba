<?php

declare(strict_types=1);

namespace App\Models;

use Carbon\CarbonImmutable;
use Database\Factories\ArticleFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Spatie\Image\Enums\Fit;
use Spatie\MediaLibrary\HasMedia;
use Spatie\MediaLibrary\InteractsWithMedia;
use Spatie\MediaLibrary\MediaCollections\Models\Collections\MediaCollection;
use Spatie\MediaLibrary\MediaCollections\Models\Media;

/**
 * Записка — публикация владельца на сайте. Черновик виден только владельцу,
 * опубликованная — всем; различает их заполненность `published_at`.
 * Мягкого удаления нет: удаление уносит запись вместе с её картинками,
 * иначе файлы удалённой записки остались бы в хранилище навсегда.
 *
 * @property int $id
 * @property string $title
 * @property string $slug
 * @property string $preview_text
 * @property string $body
 * @property string|null $seo_title
 * @property string|null $seo_description
 * @property string|null $seo_keywords
 * @property CarbonImmutable|null $published_at
 * @property CarbonImmutable|null $created_at
 * @property CarbonImmutable|null $updated_at
 */
#[Fillable([
    'title',
    'slug',
    'preview_text',
    'body',
    'published_at',
    'seo_title',
    'seo_description',
    'seo_keywords',
])]
final class Article extends Model implements HasMedia
{
    /** @use HasFactory<ArticleFactory> */
    use HasFactory, InteractsWithMedia;

    /** Картинка предпоказа: она обязательна и всегда одна. */
    public const string PREVIEW_COLLECTION = 'preview';

    /** Картинки, вставленные в полный текст записки. */
    public const string BODY_COLLECTION = 'body';

    /** Картинка предпоказа под карточку плитки: те же пропорции у всех карточек. */
    public const string CARD_CONVERSION = 'card';

    /** Картинка текста, вписанная в ширину колонки записки. */
    public const string ARTICLE_CONVERSION = 'article';

    public const string ARTICLE_MOBILE_CONVERSION = 'article-mobile';

    public const string SEO_CONVERSION = 'seo';

    public const string SEO_IMAGE_FORMAT = 'png';

    public const int SEO_IMAGE_WIDTH = 1200;

    public const int SEO_IMAGE_HEIGHT = 630;

    /** Стороны карточки плитки в пикселях. */
    public const int CARD_WIDTH = 800;

    public const int CARD_HEIGHT = 450;

    /** Наибольшая сторона картинки в тексте записки. Пиксели. */
    public const int ARTICLE_MAX_SIDE = 1600;

    public const int ARTICLE_MOBILE_MAX_SIDE = 800;

    /**
     * Get the attributes that should be cast.
     *
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'published_at' => 'datetime',
        ];
    }

    /**
     * Картинки записки: предпоказ в режиме одного файла, картинки текста —
     * своей коллекцией. Обе живут в объектном хранилище.
     */
    public function registerMediaCollections(): void
    {
        $this->addMediaCollection(self::PREVIEW_COLLECTION)->singleFile();
        $this->addMediaCollection(self::BODY_COLLECTION);
    }

    /**
     * Уменьшенные копии картинок. Карточка плитки обрезается под общие для всех
     * карточек пропорции, а картинка текста только вписывается в ширину колонки:
     * обрезать её нельзя — автор вставил её целиком.
     *
     * Копия для текста собирается сразу: её постоянный адрес уходит в разметку
     * при сохранении, и к этому моменту файл обязан существовать. Карточке
     * очередь не мешает — пока копии нет, плитка показывает оригинал.
     *
     * У картинки в векторном формате уменьшенной копии не бывает: медиатека
     * собирает копии растровыми средствами и файл, который ими не читается,
     * молча пропускает. Оба адреса берутся деградирующим способом, поэтому
     * и плитка, и разметка показывают сам SVG — он вписывается в любой размер
     * без потери качества и весит килобайты, так что уменьшать в нём нечего.
     */
    public function registerMediaConversions(?Media $media = null): void
    {
        // `fit()` по аннотациям пакета отдаёт драйвер картинки, а не саму копию,
        // поэтому настройки копии задаются до него, а размер — отдельной строкой.
        $card = $this->addMediaConversion(self::CARD_CONVERSION)
            ->performOnCollections(self::PREVIEW_COLLECTION);

        $card->fit(fit: Fit::Crop, desiredWidth: self::CARD_WIDTH, desiredHeight: self::CARD_HEIGHT);

        $inText = $this->addMediaConversion(self::ARTICLE_CONVERSION)
            ->performOnCollections(self::BODY_COLLECTION)
            ->nonQueued();

        $inText->fit(fit: Fit::Max, desiredWidth: self::ARTICLE_MAX_SIDE, desiredHeight: self::ARTICLE_MAX_SIDE);

        $mobile = $this->addMediaConversion(self::ARTICLE_MOBILE_CONVERSION)
            ->performOnCollections(self::BODY_COLLECTION)
            ->nonQueued()
            ->format('webp');

        $mobile->fit(fit: Fit::Max, desiredWidth: self::ARTICLE_MOBILE_MAX_SIDE, desiredHeight: self::ARTICLE_MOBILE_MAX_SIDE);

        $seo = $this->addMediaConversion(self::SEO_CONVERSION)
            ->performOnCollections(self::PREVIEW_COLLECTION)
            ->nonQueued()
            ->format(self::SEO_IMAGE_FORMAT);

        $seo->fit(fit: Fit::Crop, desiredWidth: self::SEO_IMAGE_WIDTH, desiredHeight: self::SEO_IMAGE_HEIGHT);
    }

    /**
     * Адрес картинки предпоказа для карточки плитки. Пока уменьшенная копия
     * не собрана очередью, отдаётся оригинал: пустого места в плитке не бывает.
     */
    public function previewCardUrl(): ?string
    {
        return $this->previewImage()?->getAvailableUrl([self::CARD_CONVERSION]);
    }

    /**
     * Опубликована ли записка.
     */
    public function isPublished(): bool
    {
        return $this->published_at !== null;
    }

    /**
     * Картинка предпоказа.
     */
    public function previewImage(): ?Media
    {
        return $this->getFirstMedia(self::PREVIEW_COLLECTION);
    }

    /**
     * Картинки, вставленные в полный текст.
     *
     * @return MediaCollection<int, Media>
     */
    public function bodyImages(): MediaCollection
    {
        return $this->getMedia(self::BODY_COLLECTION);
    }
}
