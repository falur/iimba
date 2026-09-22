<?php

declare(strict_types=1);

namespace App\Filament\Resources\Articles\Pages;

use App\Actions\Article\SaveArticle;
use App\Filament\Resources\Articles\ArticleResource;
use App\Filament\Resources\Articles\Schemas\ArticleForm;
use Filament\Resources\Pages\CreateRecord;
use Illuminate\Database\Eloquent\Model;

class CreateArticle extends CreateRecord
{
    protected static string $resource = ArticleResource::class;

    private SaveArticle $saveArticle;

    /**
     * Зависимости страницы приходят параметрами `boot()`: конструктора
     * у Livewire-компонента нет, а вызывает его контейнер.
     */
    public function boot(SaveArticle $saveArticle): void
    {
        $this->saveArticle = $saveArticle;
    }

    /**
     * Запись создаёт Action: правило адреса, обязательная картинка предпоказа
     * и перенос картинок текста одинаковы для панели и для точки MCP.
     *
     * @param  array<string, mixed>  $data
     */
    protected function handleRecordCreation(array $data): Model
    {
        return $this->saveArticle->handle(ArticleForm::toData($data));
    }
}
