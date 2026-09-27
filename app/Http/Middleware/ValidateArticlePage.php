<?php

declare(strict_types=1);

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

final class ValidateArticlePage
{
    /**
     * Handle an incoming request.
     *
     * @param  Closure(Request): (Response)  $next
     */
    public function handle(Request $request, Closure $next): Response
    {
        if ($request->query->has('page')) {
            $page = $request->query('page');

            abort_unless(boolean: is_string($page) && preg_match(pattern: '/^[1-9][0-9]*$/', subject: $page) === 1, code: 404);

            if ($page === '1') {
                $query = $request->query();
                unset($query['page']);
                $url = route('articles.index');

                if ($query !== []) {
                    $url .= '?'.http_build_query($query);
                }

                return redirect()->to(path: $url, status: 301);
            }
        }

        return $next($request);
    }
}
