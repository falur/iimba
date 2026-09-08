<?php

declare(strict_types=1);

use App\Support\VideoDuration;
use App\Support\VideoDurationReader;
use App\Support\VideoFrameSize;

test('число секунд выводится из значения параметра любой формы', function (?int $expected, string $value): void {
    expect(VideoDuration::secondsOf($value))->toBe($expected);
})->with([
    'строка с суффиксом' => [8, '8s'],
    'строка-цифры' => [15, '15'],
    'значение без числа' => [null, 'auto'],
    'ноль длительностью не является' => [null, '0'],
]);

test('из пары границ получается список целых секунд', function (): void {
    expect(VideoDuration::valuesForRange(minimum: 3, maximum: 6))->toBe(['3', '4', '5', '6'])
        ->and(VideoDuration::valuesForRange(minimum: 0, maximum: 2))->toBe(['1', '2'])
        ->and(VideoDuration::valuesForRange(minimum: 5, maximum: 1))->toBe([]);
});

test('площадь кадра выводится из разрешения и соотношения сторон', function (?int $expected, ?string $resolution, ?string $aspectRatio): void {
    expect(VideoFrameSize::pixelsFor(resolution: $resolution, aspectRatio: $aspectRatio))->toBe($expected);
})->with([
    'семьсот двадцать на шестнадцать к девяти' => [1280 * 720, '720p', '16:9'],
    'вертикальное даёт ту же площадь' => [1280 * 720, '720p', '9:16'],
    'квадрат' => [720 * 720, '720p', '1:1'],
    'заглавная буква разрешения' => [768 * 768, '768P', '1:1'],
    'четыре К' => [3840 * 2160, '4k', '16:9'],
    'без соотношения сторон площадь неизвестна' => [null, '720p', null],
    'соотношение auto площадь не задаёт' => [null, '720p', 'auto'],
    'без разрешения площадь неизвестна' => [null, null, '16:9'],
]);

test('ffprobe в образе читает длительность настоящего ролика', function (): void {
    $path = sys_get_temp_dir().'/duration-test-'.uniqid().'.mp4';

    exec(command: sprintf(
        'ffmpeg -hide_banner -loglevel error -f lavfi -i color=c=black:s=64x64:d=3 -y %s 2>&1',
        escapeshellarg($path),
    ), result_code: $exitCode);

    expect($exitCode)->toBe(0);

    try {
        expect(app(VideoDurationReader::class)->secondsOf($path))->toBe(3);
    } finally {
        @unlink($path);
    }
});

test('нечитаемый файл длительности не даёт', function (): void {
    expect(app(VideoDurationReader::class)->secondsOf(sys_get_temp_dir().'/нет-такого-файла.mp4'))->toBeNull();
});
