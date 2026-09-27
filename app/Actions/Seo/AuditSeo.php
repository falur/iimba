<?php

declare(strict_types=1);

namespace App\Actions\Seo;

use App\Actions\System\VerifyConfiguration;
use App\Data\Seo\SeoAuditResultData;
use App\Support\Seo\SeoPageResolver;
use Illuminate\Console\Command;
use Illuminate\Routing\Route as RoutingRoute;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Route;
use Lorisleiva\Actions\Concerns\AsAction;
use Throwable;

final class AuditSeo
{
    use AsAction;

    public function __construct(
        private readonly SeoPageResolver $resolver,
        private readonly VerifyConfiguration $configuration,
    ) {}

    public function handle(): SeoAuditResultData
    {
        $errors = [];
        $warnings = [];

        foreach ($this->configuration->handle() as $issue) {
            if (in_array(needle: $issue->setting, haystack: ['APP_URL', 'SEO_INDEXING_ENABLED'], strict: true)) {
                $errors[] = $issue->setting.': '.$issue->problem;
            }
        }

        foreach (Route::getRoutes()->getRoutes() as $route) {
            if (! $this->isHtmlRoute($route)) {
                continue;
            }

            if (! $this->resolver->isKnownRoute($route->getName())) {
                $errors[] = 'Нет SEO-политики для GET /'.$route->uri().' ('.($route->getName() ?? 'без имени').').';
            }
        }

        try {
            if (DB::table('articles')
                ->join(table: 'article_slug_redirects', first: 'articles.slug', operator: '=', second: 'article_slug_redirects.slug')
                ->exists()) {
                $errors[] = 'Текущий адрес записки конфликтует с историческим адресом.';
            }

            if (DB::table('articles')->whereNotNull('published_at')
                ->whereRaw("(TRIM(title) = '' OR TRIM(preview_text) = '')")->exists()) {
                $errors[] = 'Есть опубликованная записка без заголовка или описания.';
            }

            if ($this->hasDuplicates('title')) {
                $warnings[] = 'У опубликованных записок повторяется SEO-заголовок.';
            }

            if ($this->hasDuplicates('description')) {
                $warnings[] = 'У опубликованных записок повторяется SEO-описание.';
            }
        } catch (Throwable $exception) {
            $errors[] = 'Не удалось проверить адреса и метаданные записок: '.get_class($exception).'.';
        }

        return new SeoAuditResultData(errors: $errors, warnings: $warnings);
    }

    private function isHtmlRoute(RoutingRoute $route): bool
    {
        if (! in_array(needle: 'GET', haystack: $route->methods(), strict: true)) {
            return false;
        }

        $uri = $route->uri();
        $name = $route->getName();

        foreach (['mcp/articles', 'up', 'robots.txt', 'sitemap.xml'] as $nonHtmlUri) {
            if ($uri === $nonHtmlUri) {
                return false;
            }
        }

        foreach (['livewire-', 'storage/', 'tallstackui/', 'sitemaps/', 'horizon/api/',
            'filament/exports/', 'filament/imports/'] as $nonHtmlPrefix) {
            if (str_starts_with(haystack: $uri, needle: $nonHtmlPrefix)) {
                return false;
            }
        }

        return $name === null || (! str_starts_with(haystack: $name, needle: 'image-editor.')
            && ! str_starts_with(haystack: $name, needle: 'auth.social.'));
    }

    private function hasDuplicates(string $field): bool
    {
        $expression = $field === 'title'
            ? "COALESCE(NULLIF(TRIM(seo_title), ''), title)"
            : "COALESCE(NULLIF(TRIM(seo_description), ''), preview_text)";

        return DB::table('articles')
            ->whereNotNull('published_at')
            ->selectRaw($expression.' AS metadata')
            ->groupByRaw($expression)
            ->havingRaw('COUNT(*) > 1')
            ->limit(1)
            ->exists();
    }

    public function getCommandSignature(): string
    {
        return 'seo:audit';
    }

    public function getCommandDescription(): string
    {
        return 'Проверить SEO-политику маршрутов, адреса и метаданные записок';
    }

    public function asCommand(Command $command): int
    {
        $result = $this->handle();

        foreach ($result->errors as $error) {
            $command->error($error);
        }

        foreach ($result->warnings as $warning) {
            $command->warn($warning);
        }

        if ($result->errors !== []) {
            return Command::FAILURE;
        }

        $command->info('SEO-аудит пройден.');

        return Command::SUCCESS;
    }
}
