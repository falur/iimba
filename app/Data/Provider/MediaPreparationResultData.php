<?php

declare(strict_types=1);

namespace App\Data\Provider;

use Spatie\LaravelData\Data;

/**
 * Итог подготовительной ступени: значение, которое подставляется в основной
 * запрос, и идентификатор её запроса у провайдера.
 *
 * Само значение живёт ровно до второго обращения и приложением не хранится,
 * а идентификатор уходит наверх: ступень оплачивается отдельным счётом,
 * и без её идентификатора суточная сверка нашла бы только половину
 * фактической себестоимости генерации.
 */
final class MediaPreparationResultData extends Data
{
    /**
     * @param  string  $value  результат ступени, подставляемый в основной запрос
     * @param  string  $requestId  идентификатор запроса ступени у провайдера
     */
    public function __construct(
        public string $value,
        public string $requestId,
    ) {}
}
