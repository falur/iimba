<?php

declare(strict_types=1);

namespace App\Integrations\Fal;

use App\Data\Provider\AudioVoiceDescriptionData;
use App\Enums\AudioDurationUnit;
use App\Enums\AudioRangeForm;
use App\Enums\MediaSourceFileField;

/**
 * Разбор схемы входа аудио-модели у провайдера. Приложение берёт из неё
 * имена полей — основного текста, текста песни, голоса и длительности, —
 * границы длительности, предел длины текста и перечень голосов. Прочие
 * свойства схемы отбрасываются и в запрос не уходят: провайдер применяет
 * к ним свои значения по умолчанию.
 *
 * Имена полей у моделей разные, поэтому они не выводятся, а ищутся среди
 * известных приложению: основной текст называется шестью именами,
 * длительность — четырьмя в двух единицах, исходный файл — своим именем
 * у записи, своим у образца голоса и своим у ролика, а голос бывает вложен
 * в объект настроек.
 */
final class FalAudioInputSchema
{
    /** Имена поля основного текста в порядке предпочтения. */
    private const array PROMPT_FIELDS = ['text', 'gen_text', 'prompt', 'text_prompt', 'sound_effect_prompt', 'tags'];

    /** Имена поля текста песни. */
    private const array LYRICS_FIELDS = ['lyrics', 'lyrics_prompt'];

    /**
     * Пути поля голоса. Составной путь берётся, когда его первый отрезок
     * есть среди свойств входа: провайдер принимает голос вложенным объектом.
     */
    private const array VOICE_FIELDS = ['voice', 'voice_id', 'voice_name', 'voice_setting.voice_id'];

    /** Имена поля длительности. */
    private const array DURATION_FIELDS = ['duration', 'duration_seconds', 'seconds_total', 'music_length_ms'];

    /**
     * Поля, которыми модель принимает исходный файл, в порядке предпочтения.
     * Ролик стоит последним: модель, объявившая оба поля сразу, получает
     * от приложения запись — ролики ей шлёт только вид «Звук к видео»,
     * а у его моделей поля записи нет вовсе.
     */
    private const array SOURCE_FILE_FIELDS = [
        MediaSourceFileField::AudioUrl,
        MediaSourceFileField::ReferenceAudioUrl,
        MediaSourceFileField::RefAudioUrl,
        MediaSourceFileField::VideoUrl,
    ];

    /**
     * Поля, которыми модель принимает слепок голоса — результат
     * подготовительной ступени.
     */
    private const array PREPARATION_RESULT_FIELDS = ['speaker_voice_embedding_file_url'];

    /** Поля, которыми модель принимает достройку до начала записи. */
    private const array EXTENSION_START_FIELDS = ['extend_before_duration', 'extend_seconds_before'];

    /** Поля, которыми модель принимает достройку после конца записи. */
    private const array EXTENSION_END_FIELDS = ['extend_after_duration', 'extend_seconds_after', 'append_duration'];

    /** Поля, которыми модель принимает начало переделываемого участка. */
    private const array SEGMENT_START_FIELDS = ['start_time', 'segment.start_s'];

    /** Поля, которыми модель принимает конец переделываемого участка. */
    private const array SEGMENT_END_FIELDS = ['end_time', 'segment.end_s'];

    public function __construct(private readonly FalSchemaProperties $properties) {}

    /**
     * Имя поля основного текста или `null`, если модель его не принимает:
     * без него запрос собрать нечем.
     */
    public function promptFieldOf(mixed $schema): ?string
    {
        return $this->firstPresent(schema: $schema, candidates: self::PROMPT_FIELDS);
    }

    /**
     * Имя поля текста песни, если модель его принимает.
     */
    public function lyricsFieldOf(mixed $schema): ?string
    {
        return $this->firstPresent(schema: $schema, candidates: self::LYRICS_FIELDS);
    }

    /**
     * Путь поля голоса, возможно вложенный через точку.
     */
    public function voiceFieldOf(mixed $schema): ?string
    {
        return $this->firstPresent(schema: $schema, candidates: self::VOICE_FIELDS);
    }

    /**
     * Имя поля длительности, если модель её предлагает.
     */
    public function durationFieldOf(mixed $schema): ?string
    {
        return $this->firstPresent(schema: $schema, candidates: self::DURATION_FIELDS);
    }

    /**
     * Поле, которым модель принимает исходный файл. Читается так же,
     * как поле исходного ролика у видео: без него запрос вида, начинающегося
     * с готового файла, собрать нечем.
     */
    public function sourceFileFieldOf(mixed $schema): ?MediaSourceFileField
    {
        $properties = $this->properties->inputPropertiesOf($schema);

        foreach (self::SOURCE_FILE_FIELDS as $field) {
            if (array_key_exists(key: $field->value, array: $properties)) {
                return $field;
            }
        }

        return null;
    }

    /**
     * Имя поля, которым модель принимает слепок голоса со ступени подготовки.
     * Без него результат первой ступени подставить во вторую нечем, и модель
     * в каталог не берётся.
     */
    public function preparationResultFieldOf(mixed $schema): ?string
    {
        return $this->firstPresent(schema: $schema, candidates: self::PREPARATION_RESULT_FIELDS);
    }

    /**
     * Чем модель задаёт место работы: достройкой к записи или участком
     * внутри неё. `null` — ни того, ни другого модель не принимает.
     */
    public function rangeFormOf(mixed $schema): ?AudioRangeForm
    {
        if ($this->rangeFieldOf(schema: $schema, form: AudioRangeForm::Extension, isStart: false) !== null) {
            return AudioRangeForm::Extension;
        }

        return $this->rangeFieldOf(schema: $schema, form: AudioRangeForm::Segment, isStart: false) !== null
            ? AudioRangeForm::Segment
            : null;
    }

    /**
     * Имя поля пары: первого числа или второго. У части моделей первого поля
     * нет вовсе — они умеют достраивать только после конца записи.
     */
    public function rangeFieldOf(mixed $schema, AudioRangeForm $form, bool $isStart): ?string
    {
        $candidates = match (true) {
            $form === AudioRangeForm::Extension && $isStart => self::EXTENSION_START_FIELDS,
            $form === AudioRangeForm::Extension => self::EXTENSION_END_FIELDS,
            $isStart => self::SEGMENT_START_FIELDS,
            default => self::SEGMENT_END_FIELDS,
        };

        return $this->firstPresent(schema: $schema, candidates: $candidates);
    }

    /**
     * Единица поля длительности. Миллисекунды провайдер называет прямо
     * в имени поля: длительность, посланная не в той единице, даст трек
     * другой длины и счёт не по объявленной цене.
     */
    public function durationUnitOf(string $durationField): AudioDurationUnit
    {
        return str_ends_with(haystack: $durationField, needle: '_ms')
            ? AudioDurationUnit::Milliseconds
            : AudioDurationUnit::Seconds;
    }

    /**
     * Наименьшая длительность в целых секундах. Границу схема объявляет
     * в единице поля и бывает дробной, поэтому она приводится к секунде,
     * которую модель ещё принимает.
     */
    public function durationMinOf(mixed $schema, string $durationField): ?int
    {
        $bound = $this->boundOf(schema: $schema, field: $durationField, key: 'minimum');

        if ($bound === null) {
            return null;
        }

        return max(1, $this->durationUnitOf($durationField)->lowerBoundSeconds($bound));
    }

    /**
     * Наибольшая длительность в целых секундах.
     */
    public function durationMaxOf(mixed $schema, string $durationField): ?int
    {
        $bound = $this->boundOf(schema: $schema, field: $durationField, key: 'maximum');

        if ($bound === null) {
            return null;
        }

        $seconds = $this->durationUnitOf($durationField)->upperBoundSeconds($bound);

        return $seconds >= 1 ? $seconds : null;
    }

    /**
     * Предел длины основного текста, объявленный схемой. Модель без предела
     * принимает текст любой длины.
     */
    public function maxPromptCharactersOf(mixed $schema, string $promptField): ?int
    {
        $property = $this->properties->inputPropertiesOf($schema)[$promptField] ?? null;

        foreach (['maxLength', 'max_length'] as $key) {
            $limit = $this->numberOf(description: $property, key: $key);

            if ($limit !== null && $limit >= 1) {
                return (int) $limit;
            }
        }

        return null;
    }

    /**
     * Голоса, объявленные схемой. Перечисление даёт весь перечень; там, где
     * поле голоса объявлено свободной строкой, перечень состоит из одного
     * значения по умолчанию — им модель и озвучивает, пока владелец
     * не расширит перечень выпуском версии.
     *
     * @return array<int, AudioVoiceDescriptionData>
     */
    public function voicesOf(mixed $schema, string $voiceField): array
    {
        $property = $this->propertyOf(schema: $schema, field: $voiceField);
        $values = [];

        foreach ($this->properties->enumerationsOf($property) as $value) {
            if (is_string($value) && $value !== '' && ! in_array(needle: $value, haystack: $values, strict: true)) {
                $values[] = $value;
            }
        }

        if ($values === []) {
            $default = $this->defaultOf($property);

            if ($default === null) {
                return [];
            }

            $values[] = $default;
        }

        return array_map(
            fn (string $value): AudioVoiceDescriptionData => new AudioVoiceDescriptionData(
                voiceId: $value,
                name: $value,
                language: $this->languageOf($value),
            ),
            $values,
        );
    }

    /**
     * Язык, закодированный провайдером в идентификаторе голоса: `ru-RU-Alena`
     * говорит по-русски. Идентификатор без такой приставки означает
     * многоязычный голос — язык у него задаётся отдельным параметром модели,
     * и другого машиночитаемого источника языка у провайдера нет.
     */
    private function languageOf(string $voiceId): ?string
    {
        return preg_match(pattern: '/^([a-z]{2})[-_][A-Za-z]{2,4}[-_]/', subject: $voiceId, matches: $matches) === 1
            ? $matches[1]
            : null;
    }

    /**
     * Первый путь перечня, который есть среди свойств входа. Составной путь
     * опознаётся по своему первому отрезку: объект виден прямо во входе,
     * а его содержимое лежит отдельной схемой документа.
     *
     * @param  array<int, string>  $candidates
     */
    private function firstPresent(mixed $schema, array $candidates): ?string
    {
        $properties = $this->properties->inputPropertiesOf($schema);

        foreach ($candidates as $candidate) {
            $root = explode(separator: '.', string: $candidate)[0];

            if (array_key_exists(key: $root, array: $properties)) {
                return $candidate;
            }
        }

        return null;
    }

    /**
     * Описание свойства по пути. Составной путь ведёт во вложенный объект:
     * его провайдер описывает отдельной схемой документа, и по свойствам
     * входа туда не попасть.
     */
    private function propertyOf(mixed $schema, string $field): mixed
    {
        $segments = explode(separator: '.', string: $field);

        if (count($segments) > 1) {
            return $this->properties->nestedPropertyOf(schema: $schema, property: end($segments));
        }

        return $this->properties->inputPropertiesOf($schema)[$segments[0]] ?? null;
    }

    /**
     * Граница числового свойства в единице самого поля.
     */
    private function boundOf(mixed $schema, string $field, string $key): ?float
    {
        return $this->numberOf(description: $this->propertyOf(schema: $schema, field: $field), key: $key);
    }

    /**
     * Число, объявленное где-то внутри описания свойства. Провайдер кладёт
     * границы то прямо в свойство, то в один из вариантов типа.
     */
    private function numberOf(mixed $description, string $key): ?float
    {
        if (! is_array($description)) {
            return null;
        }

        foreach ($description as $name => $value) {
            if ($name === $key && (is_int($value) || is_float($value))) {
                return (float) $value;
            }

            if (is_array($value)) {
                $found = $this->numberOf(description: $value, key: $key);

                if ($found !== null) {
                    return $found;
                }
            }
        }

        return null;
    }

    /**
     * Значение поля по умолчанию, объявленное схемой.
     */
    private function defaultOf(mixed $description): ?string
    {
        if (! is_array($description)) {
            return null;
        }

        $default = $description['default'] ?? null;

        return is_string($default) && $default !== '' ? $default : null;
    }
}
