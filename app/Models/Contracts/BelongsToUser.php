<?php

declare(strict_types=1);

namespace App\Models\Contracts;

use App\Models\User;

/**
 * Запись, принадлежащая одному пользователю: чат, генерация изображения,
 * видео или аудио. Общий ответ нужен там, где владельца проверяет не сама
 * страница, а маршрут: middleware перебирает привязанные к нему записи
 * и о конкретных моделях не знает.
 */
interface BelongsToUser
{
    /**
     * Принадлежит ли запись этому пользователю.
     */
    public function belongsToUser(User $user): bool;
}
