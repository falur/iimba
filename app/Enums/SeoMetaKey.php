<?php

declare(strict_types=1);

namespace App\Enums;

use Butschster\Head\Contracts\MetaTags\MetaInterface;

enum SeoMetaKey
{
    case OgTitle;
    case OgDescription;
    case OgType;
    case OgUrl;
    case OgSiteName;
    case OgLocale;
    case OgImage;
    case OgImageSecureUrl;
    case OgImageType;
    case OgImageWidth;
    case OgImageHeight;
    case OgImageAlt;
    case TwitterCard;
    case TwitterTitle;
    case TwitterDescription;
    case TwitterImage;
    case TwitterImageAlt;
    case ArticlePublishedTime;
    case ArticleModifiedTime;

    public function key(): string
    {
        return match ($this) {
            self::OgTitle => 'og:title',
            self::OgDescription => 'og:description',
            self::OgType => 'og:type',
            self::OgUrl => 'og:url',
            self::OgSiteName => 'og:site_name',
            self::OgLocale => 'og:locale',
            self::OgImage => 'og:image',
            self::OgImageSecureUrl => 'og:image:secure_url',
            self::OgImageType => 'og:image:type',
            self::OgImageWidth => 'og:image:width',
            self::OgImageHeight => 'og:image:height',
            self::OgImageAlt => 'og:image:alt',
            self::TwitterCard => 'twitter:card',
            self::TwitterTitle => 'twitter:title',
            self::TwitterDescription => 'twitter:description',
            self::TwitterImage => 'twitter:image',
            self::TwitterImageAlt => 'twitter:image:alt',
            self::ArticlePublishedTime => 'article:published_time',
            self::ArticleModifiedTime => 'article:modified_time',
        };
    }

    public function addTo(MetaInterface $meta, string|int $content): void
    {
        $key = $this->key();
        $attribute = str_starts_with(haystack: $key, needle: 'twitter:') ? 'name' : 'property';

        $meta->addMeta(
            name: $key,
            attributes: [$attribute => $key, 'content' => e((string) $content)],
            checkNameAttribute: false,
        );
    }
}
