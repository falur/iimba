<?php

declare(strict_types=1);

namespace App\Http\Controllers\Telegram;

use App\Actions\Telegram\EnterFromMiniApp;
use App\Data\Telegram\MiniAppEntryData;
use App\Http\Controllers\Controller;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response as HttpStatus;

/**
 * Приём данных запуска встроенного приложения. Не Livewire-страница, поэтому
 * обычный контроллер: обращается сюда не человек, а скрипт страницы-приёмника,
 * получивший подписанные данные у моста Telegram.
 *
 * Ответ несёт только адрес, куда уходить браузеру. Отказ один на все причины:
 * по нему нельзя узнать ни о подписи, ни о сроке, ни о состоянии аккаунта.
 */
final class MiniAppEnterController extends Controller
{
    /** Отказ во входе: он одинаков для подделки, просрочки и блокировки. */
    private const string REFUSAL = 'Войти не удалось. Откройте приложение из бота заново.';

    public function __invoke(Request $request, EnterFromMiniApp $enterFromMiniApp): JsonResponse
    {
        $result = $enterFromMiniApp->handle(MiniAppEntryData::validateAndCreate($request));

        if (! $result->isAccepted) {
            return response()->json(
                data: ['message' => self::REFUSAL],
                status: HttpStatus::HTTP_UNAUTHORIZED,
            );
        }

        return response()->json(['redirect' => $result->destination]);
    }
}
