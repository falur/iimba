<?php

declare(strict_types=1);

namespace App\Filament\Forms\Components;

use App\Support\ArticleAttachments;
use Closure;
use Filament\Forms\Components\FileUpload;
use Illuminate\Contracts\Support\Arrayable;
use Livewire\Features\SupportFileUploads\TemporaryUploadedFile;

/**
 * Поле картинки записки: тип принятого файла определяет каталог вложений
 * по содержимому.
 *
 * Своя проверка типа у поля Filament есть — `acceptedFileTypes()` заводит
 * правило `mimetypes`, — но спрашивает она утилиту разбора содержимого,
 * а та про вектор ошибается в обе стороны: настоящую картинку с пустой
 * строкой или комментарием перед разметкой картинкой не считает, а чужую
 * разметку со вложенным `<svg>` считает. Правило приёма у каталога вложений
 * одно, и дверей оно касается всех сразу, поэтому проверка формы заменена
 * здесь на вопрос каталогу: на одни и те же байты форма отвечает то же,
 * что приём от AI-клиента и редактор полного текста.
 */
final class ArticleImageUpload extends FileUpload
{
    protected function setUp(): void
    {
        parent::setUp();

        $this->rule(static fn (ArticleAttachments $attachments): Closure => static function (string $attribute, mixed $value, Closure $fail) use ($attachments): void {
            if (! $value instanceof TemporaryUploadedFile) {
                return;
            }

            $contents = $value->get();

            if (is_string($contents) && $attachments->extensionForContents($contents) !== null) {
                return;
            }

            $fail(sprintf(
                'Такой тип картинки не принимается. Допустимы %s. Тип берётся из содержимого файла, а не из его имени.',
                ArticleAttachments::allowedFormats(),
            ));
        });
    }

    /**
     * Перечень типов — подсказка браузеру, а не правило приёма: по нему
     * окно выбора файла отбирает, что показать пользователю. Правило
     * `mimetypes`, которое заводит здесь пакет, не заводится: тип этого поля
     * читается из содержимого файла, а не из его имени.
     *
     * @param  array<string> | Arrayable<int, string> | Closure  $types
     */
    public function acceptedFileTypes(array|Arrayable|Closure $types): static
    {
        $this->acceptedFileTypes = $types;

        return $this;
    }
}
