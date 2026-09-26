<?php

declare(strict_types=1);

namespace App\Filament\Forms\Components;

use App\Actions\Article\ArticleImageRejectedException;
use App\Support\ArticleAttachments;
use Filament\Forms\Components\MarkdownEditor;
use Filament\Notifications\Notification;
use Filament\Support\Components\Attributes\ExposedLivewireMethod;
use Livewire\Attributes\Renderless;
use Livewire\Features\SupportFileUploads\TemporaryUploadedFile;

/**
 * Редактор полного текста, принимающий вложение по правилу каталога вложений
 * и называющий причину отказа.
 *
 * Правило приёма Filament проверяет сам, ещё до замыкания сохранения, и файл
 * вне правила отдаёт браузеру пустым ответом. Редактор на пустой ответ молчит:
 * ни уведомления, ни ошибки поля не появляется, а строка состояния остаётся
 * на «Загрузка картинки…» до перезагрузки страницы — обработчик отказа EasyMDE
 * подставляет в текст сообщения имя файла и на отсутствующем сообщении
 * обрывается. Текст сообщения приходит из разметки самого пакета, поэтому
 * строку состояния отсюда не расшевелить; причина отказа зато называется
 * уведомлением панели, и молчание на этом заканчивается.
 *
 * Тип файла определяется по его содержимому, а не по имени и не по тому, чем
 * файл назвал браузер, — поэтому отказ выглядит для пользователя внезапным
 * и требует объяснения особенно.
 */
final class MarkdownEditorWithAttachmentNotice extends MarkdownEditor
{
    /**
     * Вложение, дошедшее от браузера.
     *
     * Своя проверка типа у пакета здесь есть — правило `mimetypes`, — но
     * спрашивает она утилиту разбора содержимого, а та про вектор ошибается
     * в обе стороны: настоящую картинку с пустой строкой или комментарием
     * перед разметкой картинкой не считает, а чужую разметку со вложенным
     * `<svg>` считает. Правило приёма у каталога вложений одно, и дверей оно
     * касается всех сразу, поэтому про тип здесь не спрашивается никто:
     * ответит каталог, когда замыкание сохранения положит в него байты.
     * Перечень типов, объявленный полю, остаётся подсказкой браузеру — по нему
     * окно выбора файла отбирает, что показать пользователю.
     *
     * Всё остальное повторяет метод пакета: путь к файлу вложения и потолок
     * размера, единственное правило, которое типа не касается.
     */
    public function getUploadedFileAttachment(TemporaryUploadedFile|string|null $attachment = null): ?TemporaryUploadedFile
    {
        $statePath = $this->getStatePath();

        if (is_string($attachment)) {
            $attachment = data_get(target: $this->getLivewire(), key: "componentFileAttachments.{$statePath}.{$attachment}");
        } elseif ($attachment === null) {
            $attachment = data_get(target: $this->getLivewire(), key: "componentFileAttachments.{$statePath}");
        }

        if (! $attachment instanceof TemporaryUploadedFile) {
            return null;
        }

        $maxKilobytes = $this->getFileAttachmentsMaxSize();

        if ($maxKilobytes !== null && $attachment->getSize() > $maxKilobytes * 1024) {
            return null;
        }

        return $attachment;
    }

    /**
     * Адрес сохранённого вложения для разметки. Отсутствие адреса означает,
     * что вложение не принято: каталог вложений отказывает непринятому типу
     * исключением, а пустой ответ приходит от самого пакета — так он отвечает
     * на вложение, которого нет, и на превышение размера.
     */
    #[ExposedLivewireMethod]
    #[Renderless]
    public function saveUploadedFileAttachmentAndGetUrl(): ?string
    {
        try {
            $url = parent::saveUploadedFileAttachmentAndGetUrl();
        } catch (ArticleImageRejectedException) {
            $url = null;
        }

        if ($url !== null) {
            return $url;
        }

        Notification::make()
            ->danger()
            ->title('Картинка не вставлена')
            ->body(sprintf(
                'Принимаются %s до %d МБ. Тип берётся из содержимого файла, а не из его имени.',
                ArticleAttachments::allowedFormats(),
                intdiv(num1: ArticleAttachments::MAX_BYTES, num2: 1024 * 1024),
            ))
            ->send();

        return null;
    }
}
