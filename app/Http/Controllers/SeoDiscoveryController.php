<?php

declare(strict_types=1);

namespace App\Http\Controllers;

use App\Actions\Seo\BuildSitemap;
use Illuminate\Http\Request;
use Illuminate\Http\Response;

final class SeoDiscoveryController extends Controller
{
    public function __construct(
        private readonly BuildSitemap $sitemap,
    ) {}

    public function robots(Request $request): Response
    {
        $body = "User-agent: *\nAllow: /\n";

        $body .= 'Sitemap: '.route('seo.sitemap')."\n";

        return $this->respond(request: $request, body: $body, type: 'text/plain; charset=UTF-8');
    }

    public function index(Request $request): Response
    {
        return $this->respond(request: $request, body: $this->sitemap->index(), type: 'application/xml; charset=UTF-8');
    }

    private function respond(Request $request, string $body, string $type): Response
    {
        return new Response(
            content: $request->isMethod('HEAD') ? '' : $body,
            status: 200,
            headers: ['Content-Type' => $type],
        );
    }
}
