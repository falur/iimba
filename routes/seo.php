<?php

declare(strict_types=1);

use App\Http\Controllers\SeoDiscoveryController;
use Illuminate\Support\Facades\Route;

// Карты и robots читаются без сессии и профильных middleware.
Route::get(uri: '/robots.txt', action: [SeoDiscoveryController::class, 'robots'])->name('seo.robots');
Route::get(uri: '/sitemap.xml', action: [SeoDiscoveryController::class, 'index'])->name('seo.sitemap');
