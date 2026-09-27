<?php

declare(strict_types=1);

namespace App\Http\Middleware;

use App\Support\Seo\SeoPageResolver;
use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Config;
use Symfony\Component\HttpFoundation\RedirectResponse;
use Symfony\Component\HttpFoundation\Response;

final class ApplySeo
{
    public function __construct(private SeoPageResolver $resolver) {}

    /** @param Closure(Request): Response $next */
    public function handle(Request $request, Closure $next): Response
    {
        if ($request->getPathInfo() === '/up') {
            return $next($request);
        }

        $publicPath = $this->normalizedPublicPath($request);

        if (config('app.env') === 'production') {
            $origin = rtrim(string: Config::string('app.url'), characters: '/');
            $mainHost = parse_url(url: $origin, component: PHP_URL_HOST);

            if (is_string($mainHost) && ! in_array(needle: $request->getHost(),
                haystack: [$mainHost, 'www.'.$mainHost], strict: true)) {
                return new Response(content: 'Not Found', status: 404,
                    headers: ['Content-Type' => 'text/plain; charset=UTF-8', 'X-Robots-Tag' => 'noindex']);
            }

            if (is_string($mainHost) && in_array(needle: $request->getMethod(),
                haystack: ['GET', 'HEAD'], strict: true)
                && ($request->getHost() !== $mainHost || ! $request->isSecure())) {
                return new RedirectResponse(
                    url: $origin.($publicPath === null ? $request->getRequestUri() : $this->uriWithQuery(request: $request, path: $publicPath)),
                    status: 301,
                );
            }
        }

        $response = $next($request);

        if ($publicPath !== null && $response->getStatusCode() === 200
            && $request->routeIs('tools.*', 'articles.*', 'contacts', 'legal.*')) {
            return new RedirectResponse(
                url: rtrim(string: Config::string('app.url'), characters: '/').$this->uriWithQuery(request: $request, path: $publicPath),
                status: 301,
            );
        }

        $content = $response->getContent();
        $contentType = $response->headers->get(key: 'Content-Type', default: '') ?? '';

        if (! is_string($content) || str_contains(haystack: $contentType, needle: 'json')
            || str_contains(haystack: $contentType, needle: 'xml')
            || ! str_contains(haystack: $content, needle: '<head')) {
            return $response;
        }

        $seo = $this->resolver->resolve(request: $request, status: $response->getStatusCode());
        $head = view(view: 'seo.head', data: ['seo' => $seo])->render();
        $html = $content;

        foreach ([
            '/<title\b[^>]*>.*?<\/title>/is',
            '/<meta\b[^>]*\bcharset\s*=[^>]*>/i',
            '/<meta\b[^>]*\b(?:name|property)\s*=\s*["\x27](?:viewport|description|keywords|robots|og:[^"\x27]+|twitter:[^"\x27]+|article:[^"\x27]+)["\x27][^>]*>/i',
            '/<link\b[^>]*\brel\s*=\s*["\x27]canonical["\x27][^>]*>/i',
        ] as $pattern) {
            $html = preg_replace(pattern: $pattern, replacement: '', subject: $html) ?? $html;
        }

        $html = preg_replace(pattern: '/<head\b([^>]*)>/i', replacement: '<head$1>'.$head,
            subject: $html, limit: 1) ?? $html;
        $html = preg_replace_callback(
            pattern: '/<html\b[^>]*>/i',
            callback: static function (array $matches): string {
                $tag = preg_replace(pattern: '/\s+lang\s*=\s*["\x27][^"\x27]*["\x27]/i',
                    replacement: '', subject: $matches[0]) ?? $matches[0];

                return substr(string: $tag, offset: 0, length: -1).' lang="ru">';
            },
            subject: $html,
            limit: 1,
        ) ?? $html;

        $response->setContent($html);
        $response->headers->remove('Content-Length');

        if (str_starts_with(haystack: $seo->robots, needle: 'noindex')) {
            $response->headers->set(key: 'X-Robots-Tag', values: 'noindex');
        }

        return $response;
    }

    private function normalizedPublicPath(Request $request): ?string
    {
        if (! in_array(needle: $request->getMethod(), haystack: ['GET', 'HEAD'], strict: true)) {
            return null;
        }

        $path = $request->getPathInfo();

        if (preg_match(pattern: '#^/(?:tools(?:/(?:chat|images|video|audio|image-editor))?|articles(?:/[^/]+)?|contacts|legal/(?:personal-data|terms))/$#D', subject: $path) !== 1) {
            return null;
        }

        return substr(string: $path, offset: 0, length: -1);
    }

    private function uriWithQuery(Request $request, string $path): string
    {
        $query = $request->getQueryString();

        return $path.($query === null ? '' : '?'.$query);
    }
}
