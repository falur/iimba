<?php

declare(strict_types=1);

namespace Tests\Fixtures\PHPStan;

/**
 * Разбираемые правилом ключи и строковые значения перечисления. Файл не входит
 * в анализируемые пути проекта и существует только ради проверки самого правила.
 */
enum EnumCaseNamingFixture: string
{
    case TopUp = 'top_up';

    case HoldRelease = 'hold_release';

    case ChatModelsViewAny = 'chat_models.view_any';

    case top_up = 'lowercase_key';

    case HTTPTimeout = 'http_timeout';

    case UsersViewAny = 'users.viewAny';

    case Dashed = 'hold-release';

    case Shouted = 'TOP_UP';
}
