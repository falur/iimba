<?php

declare(strict_types=1);

namespace App\Mcp\Servers;

use App\Mcp\Tools\CreateArticleTool;
use App\Mcp\Tools\ListArticlesTool;
use App\Mcp\Tools\ReadArticleTool;
use App\Mcp\Tools\UpdateArticleTool;
use App\Mcp\Tools\UploadArticleImageTool;
use Laravel\Mcp\Server;
use Laravel\Mcp\Server\Attributes\Instructions;
use Laravel\Mcp\Server\Attributes\Name;
use Laravel\Mcp\Server\Attributes\Version;
use Laravel\Mcp\Server\Prompt;
use Laravel\Mcp\Server\Tool;

/**
 * Сервер MCP для записок: вход AI-клиента владельца. Инструменты прав
 * не проверяют — доступ закрыт токеном на маршруте, — а бизнес-операции
 * выполняют те же Actions, что и административная часть.
 */
#[Name('Записки ИИмба')]
#[Version('1.0.0')]
#[Instructions('Сервер ведения записок сайта иимба.рф. Перед публикацией передай seoTitle по вопросу читателя, seoDescription с пользой материала и seoKeywords с релевантными фразами без спама. Пример: create_article с title, previewText, body, image и seoTitle, seoDescription, seoKeywords; затем read_article по id и проверь сохранённые значения. OG и Twitter формируются автоматически. Старые клиенты могут опустить SEO-поля и получат fallback. Текст пишет клиент; удаление доступно только в административной части.')]
final class ArticlesServer extends Server
{
    /**
     * @var array<int, class-string<Tool>>
     */
    protected array $tools = [
        ListArticlesTool::class,
        ReadArticleTool::class,
        CreateArticleTool::class,
        UpdateArticleTool::class,
        UploadArticleImageTool::class,
    ];

    /**
     * @var array<int, class-string<Server\Resource>>
     */
    protected array $resources = [
        //
    ];

    /**
     * @var array<int, class-string<Prompt>>
     */
    protected array $prompts = [
        //
    ];
}
