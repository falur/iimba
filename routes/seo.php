<?php

declare(strict_types=1);

use App\Http\Controllers\SeoDiscoveryController;
use Illuminate\Support\Facades\Route;

// Карты и robots читаются без сессии и профильных middleware.
Route::get(uri: '/robots.txt', action: [SeoDiscoveryController::class, 'robots'])->name('seo.robots');
Route::get(uri: '/sitemap.xml', action: [SeoDiscoveryController::class, 'index'])->name('seo.sitemap');
Route::get(uri: '/sitemaps/pages.xml', action: [SeoDiscoveryController::class, 'pages'])->name('seo.sitemap.pages');
Route::get(uri: '/sitemaps/articles/{part}.xml', action: [SeoDiscoveryController::class, 'articles'])
    ->name('seo.sitemap.articles');
