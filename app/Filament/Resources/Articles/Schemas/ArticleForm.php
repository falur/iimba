<?php

declare(strict_types=1);

namespace App\Filament\Resources\Articles\Schemas;

use App\Actions\Article\ArticleImageRejectedException;
use App\Actions\Article\BuildArticleSlug;
use App\Data\Article\ArticleData;
use App\Filament\Forms\Components\ArticleImageUpload;
use App\Filament\Forms\Components\MarkdownEditorWithAttachmentNotice;
use App\Models\Article;
use App\Support\ArticleAttachments;
use Filament\Forms\Components\Placeholder;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\Toggle;
use Filament\Schemas\Components\Utilities\Get;
use Filament\Schemas\Components\Utilities\Set;
use Filament\Schemas\Schema;
use Illuminate\Support\Str;
use Livewire\Features\SupportFileUploads\TemporaryUploadedFile;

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
                    ->helperText('При создании подставляется из заголовка. При изменении прежний адрес перенаправит на новый; занятый адрес получит свободный суффикс.'),

                Textarea::make('preview_text')
                    ->label('Текст предпоказа')
                    ->required()
                    ->maxLength(500)
                    ->live(onBlur: true)
                    ->rows(3)
                    ->helperText('Виден в плитке раздела, не длиннее 500 знаков.'),

                TextInput::make('seo_title')
                    ->label('Заголовок в поиске')
                    ->maxLength(255)
                    ->live(onBlur: true)
                    ->helperText('Без значения используется заголовок записки.'),

                Textarea::make('seo_description')
                    ->label('Описание в поиске')
                    ->maxLength(500)
                    ->live(onBlur: true)
                    ->rows(3)
                    ->helperText('Без значения используется текст предпоказа.'),

                TextInput::make('seo_keywords')
                    ->label('Тематические фразы')
                    ->maxLength(500)
                    ->live(onBlur: true)
                    ->helperText('Фразы через запятую, без повторов и нерелевантных слов. Без значения используется заголовок.'),

                Placeholder::make('seo_preview')
                    ->label('Как выглядит в поиске')
                    ->content(static function (Get $get): string {
                        $titleValue = $get('seo_title') ?: $get('title');
                        $descriptionValue = $get('seo_description') ?: $get('preview_text');
                        $keywordsValue = $get('seo_keywords') ?: $get('title');
                        $title = trim(is_string($titleValue) ? $titleValue : '');
                        $description = trim(is_string($descriptionValue) ? $descriptionValue : '');
                        $keywords = trim(is_string($keywordsValue) ? $keywordsValue : '');

                        return sprintf('Заголовок: %s. Описание: %s. Фразы: %s.', $title, $description, $keywords);
                    })
                    ->columnSpanFull(),

                ArticleImageUpload::make('preview_image_path')
                    ->label('Картинка предпоказа')
                    ->required()
                    ->acceptedFileTypes(array_keys(ArticleAttachments::ALLOWED_TYPES))
                    ->maxSize(self::maxKilobytes())
                    ->getUploadedFileNameForStorageUsing(
                        static fn (TemporaryUploadedFile $file, ArticleAttachments $attachments): string => self::attachmentFileName(file: $file, attachments: $attachments),
                    )
                    ->disk(fn (ArticleAttachments $attachments): string => $attachments->diskName())
                    ->directory(ArticleAttachments::DIRECTORY)
                    ->visibility('public')
                    ->helperText(self::attachmentNotice('Обязательна: без неё записка не сохраняется.')),

                MarkdownEditorWithAttachmentNotice::make('body')
                    ->label('Полный текст')
                    ->required()
                    ->fileAttachmentsDisk(fn (ArticleAttachments $attachments): string => $attachments->diskName())
                    ->fileAttachmentsDirectory(ArticleAttachments::DIRECTORY)
                    ->fileAttachmentsAcceptedFileTypes(array_keys(ArticleAttachments::ALLOWED_TYPES))
                    ->fileAttachmentsMaxSize(self::maxKilobytes())
                    ->saveUploadedFileAttachmentUsing(
                        static fn (TemporaryUploadedFile $file, ArticleAttachments $attachments): string => self::storeAttachment(file: $file, attachments: $attachments),
                    )
                    ->columnSpanFull()
                    ->helperText(self::attachmentNotice('Разметка Markdown. Вставленные изображения переезжают к записке при сохранении.')),

                Toggle::make('is_published')
                    ->label('Опубликована')
                    ->helperText('Снятый признак возвращает записку в черновики и убирает её из публичного раздела.'),
            ]);
    }

    /**
     * Потолок размера вложения в килобайтах: правилами Laravel размер файла
     * задаётся только так.
     */
    private static function maxKilobytes(): int
    {
        return intdiv(num1: ArticleAttachments::MAX_BYTES, num2: 1024);
    }

    /**
     * Подсказка поля: своё пояснение и общее правило приёма. Перечень форматов
     * и потолок размера берутся у самого каталога вложений, а не повторяются
     * строкой: подсказка, разошедшаяся с правилом, обещает пользователю не то,
     * что приём выполняет.
     */
    private static function attachmentNotice(string $explanation): string
    {
        return sprintf(
            '%s Принимаются %s до %d МБ.',
            $explanation,
            ArticleAttachments::allowedFormats(),
            intdiv(num1: ArticleAttachments::MAX_BYTES, num2: 1024 * 1024),
        );
    }

    /**
     * Байты вложения. Читаются они и ради типа, и ради самого сохранения:
     * тип вложения приложение определяет по содержимому.
     */
    private static function attachmentContents(TemporaryUploadedFile $file): string
    {
        $contents = $file->get();

        if (! is_string($contents)) {
            throw ArticleImageRejectedException::make('Картинка не читается.');
        }

        return $contents;
    }

    /**
     * Расширение вложения по его содержимому. Расширение клиента
     * не переносится: оно приходит вместе с файлом и типу ничего не обещает,
     * а каталог вложений раздаётся публично. Спрашивается тут тот же каталог,
     * что и у прочих дверей, — средства формы про тип не спрашиваются нигде.
     */
    private static function attachmentExtension(string $contents, ArticleAttachments $attachments): string
    {
        $extension = $attachments->extensionForContents($contents);

        if ($extension === null) {
            throw ArticleImageRejectedException::make(sprintf(
                'Такой тип картинки не принимается. Допустимы %s.',
                ArticleAttachments::allowedFormats(),
            ));
        }

        return $extension;
    }

    /**
     * Имя, под которым вложение ложится во временный каталог: то же, что даёт
     * приём картинки от AI-клиента, — случайный идентификатор и расширение
     * из закрытого перечня.
     */
    private static function attachmentFileName(TemporaryUploadedFile $file, ArticleAttachments $attachments): string
    {
        $extension = self::attachmentExtension(contents: self::attachmentContents($file), attachments: $attachments);

        return Str::uuid()->toString().'.'.$extension;
    }

    /**
     * Картинка, вставленная в редакторе, ложится во временный каталог тем же
     * путём, что и принятая от AI-клиента: одна дверь в каталог — одно правило
     * имени и расширения.
     */
    private static function storeAttachment(TemporaryUploadedFile $file, ArticleAttachments $attachments): string
    {
        $contents = self::attachmentContents($file);

        return $attachments->store(
            contents: $contents,
            extension: self::attachmentExtension(contents: $contents, attachments: $attachments),
        );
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
            seoTitle: self::nullableText(data: $data, field: 'seo_title'),
            seoDescription: self::nullableText(data: $data, field: 'seo_description'),
            seoKeywords: self::nullableText(data: $data, field: 'seo_keywords'),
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

    /** @param array<string, mixed> $data */
    private static function nullableText(array $data, string $field): ?string
    {
        $value = self::text(data: $data, field: $field);

        return $value === '' ? null : $value;
    }
}
