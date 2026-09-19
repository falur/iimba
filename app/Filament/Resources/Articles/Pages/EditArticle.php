<?php

declare(strict_types=1);

namespace App\Filament\Resources\Articles\Pages;

use App\Actions\Article\SaveArticle;
use App\Filament\Resources\Articles\ArticleResource;
use App\Filament\Resources\Articles\Schemas\ArticleForm;
use App\Models\Article;
use Filament\Actions\DeleteAction;
use Filament\Resources\Pages\EditRecord;
use Illuminate\Database\Eloquent\Model;

class EditArticle extends EditRecord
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
     * @return array<int, DeleteAction>
     */
    protected function getHeaderActions(): array
    {
        return [
            DeleteAction::make()
                ->modalDescription('Записка удаляется вместе с её картинками. Отменить удаление нельзя.'),
        ];
    }

    /**
     * Признака публикации и картинки предпоказа среди полей записи нет:
     * первый выводится из даты публикации, вторая живёт в медиатеке.
     *
     * @param  array<string, mixed>  $data
     * @return array<string, mixed>
     */
    protected function mutateFormDataBeforeFill(array $data): array
    {
        $article = $this->getRecord();

        return $article instanceof Article ? ArticleForm::fill(data: $data, article: $article) : $data;
    }

    /**
     * Запись сохраняет Action — тот же, что и при создании и в точке MCP.
     *
     * @param  array<string, mixed>  $data
     */
    protected function handleRecordUpdate(Model $record, array $data): Model
    {
        return $record instanceof Article
            ? $this->saveArticle->handle(data: ArticleForm::toData($data), article: $record)
            : $record;
    }
}
