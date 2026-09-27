<?php

declare(strict_types=1);

namespace App\Http\Controllers;

use App\Actions\Seo\BuildSitemap;
use App\Support\Seo\SeoPageResolver;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\Config;

final class SeoDiscoveryController extends Controller
{
    public function __construct(
        private readonly SeoPageResolver $resolver,
        private readonly BuildSitemap $sitemap,
    ) {}

    public function robots(Request $request): Response
    {
        $body = "User-agent: *\nAllow: /\n";

        if ($this->resolver->indexingEnabledFor($request)) {
            $body .= 'Sitemap: '.rtrim(string: Config::string('app.url'), characters: '/')."/sitemap.xml\n";
        }

        return $this->respond(request: $request, body: $body, type: 'text/plain; charset=UTF-8');
    }

    public function index(Request $request): Response
    {
        if (! $this->resolver->indexingEnabledFor($request)) {
            return $this->notFound();
        }

        return $this->respond(request: $request, body: $this->sitemap->index(), type: 'application/xml; charset=UTF-8');
    }

    public function pages(Request $request): Response
    {
        if (! $this->resolver->indexingEnabledFor($request)) {
            return $this->notFound();
        }

        return $this->respond(request: $request, body: $this->sitemap->pages(), type: 'application/xml; charset=UTF-8');
    }

    public function articles(Request $request, string $part): Response
    {
        if (! $this->resolver->indexingEnabledFor($request)
            || preg_match(pattern: '/^[1-9][0-9]*$/', subject: $part) !== 1
            || strlen($part) > 9) {
            return $this->notFound();
        }

        $body = $this->sitemap->articles((int) $part);

        return $body === null
            ? $this->notFound()
            : $this->respond(request: $request, body: $body, type: 'application/xml; charset=UTF-8');
    }

    private function respond(Request $request, string $body, string $type): Response
    {
        return new Response(
            content: $request->isMethod('HEAD') ? '' : $body,
            status: 200,
            headers: ['Content-Type' => $type],
        );
    }

    private function notFound(): Response
    {
        return new Response(content: 'Not Found', status: 404, headers: [
            'Content-Type' => 'text/plain; charset=UTF-8',
            'X-Robots-Tag' => 'noindex',
        ]);
    }
}
