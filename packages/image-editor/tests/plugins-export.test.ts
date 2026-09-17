import { expect, test } from 'vitest';
import {
    DEFAULT_EXPORT_FORMATS,
    DEFAULT_MAX_EXPORT_SCALE,
    DEFAULT_MIN_EXPORT_SCALE,
    MAX_EXPORT_QUALITY,
    MIN_EXPORT_QUALITY,
    clampExportQuality,
    clampExportScale,
    exportFileExtension,
    exportFileName,
    resolveExportFormat,
} from '../src/plugins/export';

const limits = { min: DEFAULT_MIN_EXPORT_SCALE, max: DEFAULT_MAX_EXPORT_SCALE };

test('масштаб снимка зажимается в пределы плагина', () => {
    expect(clampExportScale(2, limits)).toBe(2);
    expect(clampExportScale(100, limits)).toBe(DEFAULT_MAX_EXPORT_SCALE);
    expect(clampExportScale(0, limits)).toBe(DEFAULT_MIN_EXPORT_SCALE);
    expect(clampExportScale(Number.NaN, limits)).toBe(DEFAULT_MIN_EXPORT_SCALE);
});

test('пределы масштаба задаёт плагин, а не ядро', () => {
    expect(clampExportScale(6, { min: 1, max: 8 })).toBe(6);
    expect(clampExportScale(6, { min: 1, max: 2 })).toBe(2);
});

test('качество JPEG зажимается в пределы', () => {
    expect(clampExportQuality(0.8)).toBe(0.8);
    expect(clampExportQuality(5)).toBe(MAX_EXPORT_QUALITY);
    expect(clampExportQuality(0)).toBe(MIN_EXPORT_QUALITY);
    expect(clampExportQuality(Number.NaN)).toBe(MAX_EXPORT_QUALITY);
});

test('формат выбирается только из разрешённых', () => {
    expect(resolveExportFormat('jpeg', DEFAULT_EXPORT_FORMATS)).toBe('jpeg');
    expect(resolveExportFormat('webp', DEFAULT_EXPORT_FORMATS)).toBe('png');
    expect(resolveExportFormat('png', ['jpeg'])).toBe('jpeg');
    expect(resolveExportFormat('png', [])).toBe('png');
});

test('расширение файла следует за форматом', () => {
    expect(exportFileExtension('png')).toBe('png');
    expect(exportFileExtension('jpeg')).toBe('jpg');
});

test('имя файла говорит, что это и когда собрано', () => {
    const at = new Date(2026, 8, 16, 18, 45);

    expect(exportFileName('изображение', 'png', at)).toBe('изображение-2026-09-16-1845.png');
    expect(exportFileName('изображение', 'jpeg', at)).toBe('изображение-2026-09-16-1845.jpg');
});

test('имя файла не ломается знаками, запрещёнными в имени', () => {
    const at = new Date(2026, 8, 16, 18, 45);

    expect(exportFileName('  мой/кот: *первый*  ', 'png', at)).toBe(
        'мой-кот-первый-2026-09-16-1845.png',
    );
    expect(exportFileName('   ', 'png', at)).toBe('изображение-2026-09-16-1845.png');
});
