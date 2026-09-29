<?php

declare(strict_types=1);

namespace App\Support\Seo;

use App\Data\Seo\OgData;
use App\Data\Seo\SeoData;
use App\Data\Seo\TwitterData;
use App\Enums\SeoMetaKey;
use Butschster\Head\Contracts\MetaTags\MetaInterface;
use LogicException;

final class Seo
{
    private ?SeoData $data = null;

    public function __construct(private readonly MetaInterface $meta) {}

    public function make(
        string $title,
        string $description,
        string $keywords,
        string $robots,
        ?string $canonical,
        ?OgData $og,
        ?TwitterData $twitter,
    ): void {
        $this->data = null;
        $this->meta->reset();
        $this->meta->setTitle($title);
        $this->meta->setDescription($description);
        $this->meta->setKeywords($keywords);
        $this->meta->setRobots($robots);

        if ($canonical !== null) {
            $this->meta->setCanonical($canonical);
        }

        if ($og !== null) {
            SeoMetaKey::OgTitle->addTo(meta: $this->meta, content: $og->title);
            SeoMetaKey::OgDescription->addTo(meta: $this->meta, content: $og->description);
            SeoMetaKey::OgType->addTo(meta: $this->meta, content: $og->type);
            SeoMetaKey::OgUrl->addTo(meta: $this->meta, content: $og->url);
            SeoMetaKey::OgSiteName->addTo(meta: $this->meta, content: $og->siteName);
            SeoMetaKey::OgLocale->addTo(meta: $this->meta, content: $og->locale);
            SeoMetaKey::OgImage->addTo(meta: $this->meta, content: $og->image->url);

            if ($og->imageSecureUrl !== null) {
                SeoMetaKey::OgImageSecureUrl->addTo(meta: $this->meta, content: $og->imageSecureUrl);
            }

            SeoMetaKey::OgImageType->addTo(meta: $this->meta, content: $og->image->mimeType);
            SeoMetaKey::OgImageWidth->addTo(meta: $this->meta, content: $og->image->width);
            SeoMetaKey::OgImageHeight->addTo(meta: $this->meta, content: $og->image->height);
            SeoMetaKey::OgImageAlt->addTo(meta: $this->meta, content: $og->image->alt);

            if ($og->publishedAt !== null) {
                SeoMetaKey::ArticlePublishedTime->addTo(meta: $this->meta, content: $og->publishedAt);
            }

            if ($og->modifiedAt !== null) {
                SeoMetaKey::ArticleModifiedTime->addTo(meta: $this->meta, content: $og->modifiedAt);
            }
        }

        if ($twitter !== null) {
            SeoMetaKey::TwitterCard->addTo(meta: $this->meta, content: $twitter->card);
            SeoMetaKey::TwitterTitle->addTo(meta: $this->meta, content: $twitter->title);
            SeoMetaKey::TwitterDescription->addTo(meta: $this->meta, content: $twitter->description);
            SeoMetaKey::TwitterImage->addTo(meta: $this->meta, content: $twitter->imageUrl);
            SeoMetaKey::TwitterImageAlt->addTo(meta: $this->meta, content: $twitter->imageAlt);
        }

        $this->data = new SeoData(
            title: $title,
            description: $description,
            keywords: $keywords,
            robots: $robots,
            canonical: $canonical,
            og: $og,
            twitter: $twitter,
        );
    }

    public function data(): SeoData
    {
        return $this->data ?? throw new LogicException('SEO must be configured explicitly before rendering the page.');
    }

    public function render(): string
    {
        $this->data();

        return $this->meta->toHtml();
    }
}
