<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<title>{{ $seo->title }}</title>
<meta name="description" content="{{ $seo->description }}">
<meta name="keywords" content="{{ $seo->keywords }}">
<meta name="robots" content="{{ $seo->robots }}">
@if ($seo->canonicalUrl !== null)
<link rel="canonical" href="{{ $seo->canonicalUrl }}">
@endif
<meta property="og:title" content="{{ $seo->title }}">
<meta property="og:description" content="{{ $seo->description }}">
<meta property="og:type" content="{{ $seo->type }}">
<meta property="og:url" content="{{ $seo->pageUrl }}">
<meta property="og:site_name" content="{{ config('app.name') }}">
<meta property="og:locale" content="ru_RU">
<meta property="og:image" content="{{ $seo->imageUrl }}">
<meta property="og:image:secure_url" content="{{ preg_replace('/^http:\/\//', 'https://', $seo->imageUrl) }}">
<meta property="og:image:type" content="{{ $seo->imageMimeType }}">
<meta property="og:image:width" content="{{ $seo->imageWidth }}">
<meta property="og:image:height" content="{{ $seo->imageHeight }}">
<meta property="og:image:alt" content="{{ $seo->imageAlt }}">
<meta name="twitter:card" content="summary_large_image">
<meta name="twitter:title" content="{{ $seo->title }}">
<meta name="twitter:description" content="{{ $seo->description }}">
<meta name="twitter:image" content="{{ $seo->imageUrl }}">
<meta name="twitter:image:alt" content="{{ $seo->imageAlt }}">
@if ($seo->publishedTime !== null)
<meta property="article:published_time" content="{{ $seo->publishedTime }}">
@endif
@if ($seo->modifiedTime !== null)
<meta property="article:modified_time" content="{{ $seo->modifiedTime }}">
@endif
