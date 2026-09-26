<?php

declare(strict_types=1);

namespace App\Models;

use Carbon\CarbonImmutable;
use Database\Factories\ImageEditorProjectFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Сохранённая работа пользователя в редакторе изображений: имя и документ
 * сцены. Документ хранится строкой JSON и приложением не разбирается —
 * его читает и пишет только пакет редактора.
 *
 * @property int $id
 * @property int $user_id
 * @property string $name
 * @property string $document
 * @property CarbonImmutable|null $created_at
 * @property CarbonImmutable|null $updated_at
 * @property-read User $user
 */
#[Fillable([
    'user_id',
    'name',
    'document',
])]
final class ImageEditorProject extends Model
{
    /** @use HasFactory<ImageEditorProjectFactory> */
    use HasFactory;

    /** Наибольшая длина имени проекта в знаках. */
    public const int MAX_NAME_LENGTH = 255;

    /** Наибольший размер документа сцены в байтах — 2 МБ. */
    public const int MAX_DOCUMENT_BYTES = 2 * 1024 * 1024;

    /**
     * @return BelongsTo<User, $this>
     */
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    /**
     * Принадлежит ли проект этому аккаунту.
     */
    public function belongsToUser(User $user): bool
    {
        return $this->user_id === $user->id;
    }
}
