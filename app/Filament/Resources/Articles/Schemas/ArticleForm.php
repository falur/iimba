<?php

declare(strict_types=1);

namespace App\Filament\Resources\Articles\Schemas;

use App\Actions\Article\BuildArticleSlug;
use App\Data\Article\ArticleData;
use App\Models\Article;
use App\Support\ArticleAttachments;
use Filament\Forms\Components\FileUpload;
use Filament\Forms\Components\MarkdownEditor;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\Toggle;
use Filament\Schemas\Components\Utilities\Set;
use Filament\Schemas\Schema;

class ArticleForm
{
    public static function configure(Schema $schema): Schema
    {
        return $schema
            ->components([
                TextInput::make('title')
                    ->label('Заголовок')
                    ->required()
                    ->maxLength(255)
                    ->live(onBlur: true)
                    ->afterStateUpdated(static function (
                        ?string $state,
                        ?Article $record,
                        Set $set,
                        BuildArticleSlug $buildArticleSlug,
                    ): void {
                        if ($record instanceof Article || $state === null) {
                            return;
                        }

                        $set('slug', $buildArticleSlug->handle($state));
                    })
                    ->helperText('Он же становится заголовком вкладки на странице записки.'),

                TextInput::make('slug')
                    ->label('Адрес')
                    ->maxLength(255)
                    ->unique(ignoreRecord: true)
                    ->helperText('Подставляется из заголовка и остаётся правимым. Занятый адрес получит номер записки.'),

                Textarea::make('preview_text')
                    ->label('Текст предпоказа')
                    ->required()
                    ->maxLength(500)
                    ->rows(3)
                    ->helperText('Виден в плитке раздела, не длиннее 500 знаков.'),

                FileUpload::make('preview_image_path')
                    ->label('Картинка предпоказа')
                    ->required()
                    ->image()
                    ->disk(fn (ArticleAttachments $attachments): string => $attachments->diskName())
                    ->directory(ArticleAttachments::DIRECTORY)
                    ->visibility('public')
                    ->helperText('Обязательна: без неё записка не сохраняется.'),

                MarkdownEditor::make('body')
                    ->label('Полный текст')
                    ->required()
                    ->fileAttachmentsDisk(fn (ArticleAttachments $attachments): string => $attachments->diskName())
                    ->fileAttachmentsDirectory(ArticleAttachments::DIRECTORY)
                    ->columnSpanFull()
                    ->helperText('Разметка Markdown. Вставленные изображения переезжают к записке при сохранении.'),

                Toggle::make('is_published')
                    ->label('Опубликована')
                    ->helperText('Снятый признак возвращает записку в черновики и убирает её из публичного раздела.'),
            ]);
    }

    /**
     * Заполненная форма — в объект сохранения. Имена полей знает форма,
     * поэтому перевод живёт рядом с ними.
     *
     * @param  array<string, mixed>  $data
     */
    public static function toData(array $data): ArticleData
    {
        $slug = self::text(data: $data, field: 'slug');

        return new ArticleData(
            title: self::text(data: $data, field: 'title'),
            previewText: self::text(data: $data, field: 'preview_text'),
            body: self::text(data: $data, field: 'body'),
            isPublished: ($data['is_published'] ?? false) === true,
            slug: $slug === '' ? null : $slug,
            previewImagePath: self::previewImagePath($data),
        );
    }

    /**
     * Состояние формы записки с полями, которых нет у самой записи:
     * признак публикации и путь картинки предпоказа.
     *
     * @param  array<string, mixed>  $data
     * @return array<string, mixed>
     */
    public static function fill(array $data, Article $article): array
    {
        $data['is_published'] = $article->isPublished();
        $data['preview_image_path'] = $article->previewImage()?->getPathRelativeToRoot();

        return $data;
    }

    /**
     * Путь загруженной картинки предпоказа. Поле отдаёт либо строку,
     * либо набор из одного файла.
     *
     * @param  array<string, mixed>  $data
     */
    private static function previewImagePath(array $data): ?string
    {
        $state = $data['preview_image_path'] ?? null;

        if (is_array($state)) {
            $state = reset($state);
        }

        return is_string($state) && $state !== '' ? $state : null;
    }

    /**
     * Строковое значение поля формы.
     *
     * @param  array<string, mixed>  $data
     */
    private static function text(array $data, string $field): string
    {
        $value = $data[$field] ?? null;

        return is_string($value) ? trim($value) : '';
    }
}
