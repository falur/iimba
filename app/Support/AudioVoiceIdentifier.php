<?php

declare(strict_types=1);

namespace App\Support;

use App\Data\Provider\AudioVoiceDescriptionData;

/**
 * Разбор идентификатора голоса на показываемое имя и язык. Язык провайдер
 * кладёт в сам идентификатор двумя способами, и оба встречаются в каталоге:
 * приставкой в начале — `ru-RU-Alena` говорит по-русски — и припиской
 * в скобках на конце — `Olivia (en)` говорит по-английски. Идентификатор
 * без того и другого означает многоязычный голос: язык у него задаётся
 * отдельным параметром модели, и другого машиночитаемого источника языка
 * у провайдера нет.
 *
 * Прочитанный язык из имени убирается: форма показывает его отдельной
 * отметкой под именем, и в самом имени он был бы повтором. Идентификатор
 * при этом остаётся полным — им голос уходит в запрос.
 *
 * Разбор один на оба источника перечня — схему провайдера и перечень
 * приложения, — чтобы имя и язык голоса не зависели от того, откуда он
 * пришёл.
 */
final class AudioVoiceIdentifier
{
    /** Язык приставкой в начале: `ru-RU-Alena`. */
    private const string PREFIX_PATTERN = '/^([a-z]{2})[-_][A-Za-z]{2,4}[-_]/';

    /** Язык припиской в скобках на конце: `Olivia (en)`. */
    private const string SUFFIX_PATTERN = '/\s*\(([a-z]{2})\)$/';

    /**
     * Голос, описанный своим идентификатором.
     */
    public static function describe(string $voiceId): AudioVoiceDescriptionData
    {
        if (preg_match(pattern: self::PREFIX_PATTERN, subject: $voiceId, matches: $prefix) === 1) {
            return new AudioVoiceDescriptionData(
                voiceId: $voiceId,
                name: self::nameWithout(voiceId: $voiceId, language: $prefix[0], isPrefix: true),
                language: $prefix[1],
            );
        }

        if (preg_match(pattern: self::SUFFIX_PATTERN, subject: $voiceId, matches: $suffix) === 1) {
            return new AudioVoiceDescriptionData(
                voiceId: $voiceId,
                name: self::nameWithout(voiceId: $voiceId, language: $suffix[0], isPrefix: false),
                language: $suffix[1],
            );
        }

        return new AudioVoiceDescriptionData(voiceId: $voiceId, name: $voiceId, language: null);
    }

    /**
     * Имя без отметки языка. Идентификатор, кроме отметки ничего
     * не содержащий, остаётся именем целиком: пустое имя показать нечем.
     */
    private static function nameWithout(string $voiceId, string $language, bool $isPrefix): string
    {
        $length = mb_strlen($language);

        $name = $isPrefix
            ? mb_substr(string: $voiceId, start: $length)
            : mb_substr(string: $voiceId, start: 0, length: -$length);

        return $name === '' ? $voiceId : $name;
    }
}
