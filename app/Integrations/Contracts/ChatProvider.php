<?php

declare(strict_types=1);

namespace App\Integrations\Contracts;

use App\Data\Provider\ChatCompletionChunkData;
use App\Data\Provider\ChatCompletionRequestData;
use App\Data\Provider\ChatCompletionResultData;
use App\Data\Provider\ChatModelCatalogData;
use Closure;

/**
 * Единственный выход к провайдеру языковых моделей. За контрактом скрыты формат
 * запроса, разбор ответа, обработка ошибок и приведение единиц провайдера
 * к внутренним. Ошибки провайдера, прокси и таймаута наружу исключением
 * транспорта не выходят: обе операции возвращают результат с причиной.
 */
interface ChatProvider
{
    /**
     * Описания чат-моделей перечня приложения. Коды, которых у провайдера нет,
     * возвращаются отдельным списком; всё, что не отдаёт текстовый ответ,
     * провайдер отбрасывает сам.
     *
     * @param  array<int, string>  $modelCodes  коды моделей перечня приложения
     */
    public function chatModelDescriptions(array $modelCodes): ChatModelCatalogData;

    /**
     * Потоковое дополнение чата. Обработчик вызывается на каждый пришедший
     * текстовый фрагмент; возвращённый им `false` останавливает генерацию,
     * и результат приходит со статусом остановки.
     *
     * @param  Closure(ChatCompletionChunkData): bool  $onChunk
     */
    public function streamChatCompletion(ChatCompletionRequestData $request, Closure $onChunk): ChatCompletionResultData;
}
