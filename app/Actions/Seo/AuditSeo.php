<?php

declare(strict_types=1);

namespace App\Actions\Seo;

use App\Actions\System\VerifyConfiguration;
use App\Data\Seo\SeoAuditResultData;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;
use Lorisleiva\Actions\Concerns\AsAction;
use Throwable;

final class AuditSeo
{
    use AsAction;

    public function __construct(
        private readonly VerifyConfiguration $configuration,
    ) {}

    public function handle(): SeoAuditResultData
    {
        $errors = [];
        $warnings = [];

        foreach ($this->configuration->handle() as $issue) {
            if ($issue->setting === 'APP_URL') {
                $errors[] = $issue->setting.': '.$issue->problem;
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
        return 'Проверить адреса и метаданные записок';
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
