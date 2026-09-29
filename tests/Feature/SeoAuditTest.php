<?php

declare(strict_types=1);

use App\Actions\Seo\AuditSeo;
use App\Models\Article;
use Illuminate\Support\Facades\DB;
use Symfony\Component\Console\Command\Command;

test('аудит проходит при согласованных адресах и метаданных записок', function (): void {
    $result = app(AuditSeo::class)->handle();

    expect($result->errors)->toBeEmpty();
    $this->artisan('seo:audit')->assertExitCode(Command::SUCCESS);
});

test('опубликованная записка без заголовка и описания отклоняется', function (): void {
    Article::factory()->create([
        'title' => ' ',
        'preview_text' => ' ',
        'published_at' => now(),
    ]);

    $result = app(AuditSeo::class)->handle();

    expect(implode(' ', $result->errors))->toContain('без заголовка или описания');
    $this->artisan('seo:audit')->assertExitCode(Command::FAILURE);
});

test('конфликт текущего и исторического адреса является ошибкой аудита', function (): void {
    $current = Article::factory()->create();
    $historical = Article::factory()->create();

    DB::table('article_slug_redirects')->insert([
        'article_id' => $historical->getKey(),
        'slug' => $current->slug,
        'created_at' => now(),
    ]);

    expect(implode(' ', app(AuditSeo::class)->handle()->errors))->toContain('конфликтует');
});

test('повтор SEO-заголовка предупреждает, но не останавливает аудит', function (): void {
    Article::factory()->count(2)->create(['seo_title' => 'Один заголовок']);

    $result = app(AuditSeo::class)->handle();

    expect($result->errors)->toBeEmpty()
        ->and(implode(' ', $result->warnings))->toContain('SEO-заголовок');
    $this->artisan('seo:audit')->assertExitCode(Command::SUCCESS);
});
