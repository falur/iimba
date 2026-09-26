import { expect, test } from 'vitest';
import {
    DEFAULT_TEXT_DATA,
    DEFAULT_TEXT_EFFECTS,
    type TextEffects,
} from '../src/plugins/text/text-data';
import {
    effectOffset,
    foregroundTextPaint,
    textEffectLayers,
} from '../src/plugins/text/effect-layers';

function text(effects: Partial<TextEffects>) {
    return { ...DEFAULT_TEXT_DATA, effects: { ...DEFAULT_TEXT_EFFECTS, ...effects } };
}

test('прозрачный контур отключает заливку, а не подменяет её цветом холста', () => {
    const data = text({ hollowEnabled: true, hollowWidth: 4, hollowColor: '#123456' });
    expect(foregroundTextPaint(data)).toMatchObject({
        fillEnabled: false,
        strokeWidth: 4,
        stroke: '#123456',
    });
    expect(textEffectLayers(data)).toEqual([]);
    expect(foregroundTextPaint(text({})).fillEnabled).toBe(true);
});

test('подсветка окружает текст без направленного смещения', () => {
    expect(
        textEffectLayers(
            text({ glowEnabled: true, glowColor: '#abcdef', glowBlur: 24, glowOpacity: 0.6 }),
        ),
    ).toEqual([
        expect.objectContaining({
            fill: '#abcdef',
            shadowColor: '#abcdef',
            shadowBlur: 24,
            opacity: 0.6,
            x: 0,
            y: 0,
            shadowEnabled: true,
        }),
    ]);
});

test('эхо рисуется от дальней копии к ближней и затухает', () => {
    const layers = textEffectLayers(
        text({ echoEnabled: true, echoCount: 3, echoDistance: 12, echoAngle: 0 }),
    );
    expect(layers.map((layer) => layer.x)).toEqual([36, 24, 12]);
    expect(layers[0]!.opacity).toBeLessThan(layers[2]!.opacity);
    expect(effectOffset(10, 90).y).toBeCloseTo(10);
    expect(effectOffset(10, -90).y).toBeCloseTo(-10);
});

test('совмещение оставляет основной контур и сдвигает цветную заливку', () => {
    const data = text({
        spliceEnabled: true,
        spliceDistance: 9,
        spliceAngle: 0,
        spliceColor: '#abcdef',
    });
    expect(foregroundTextPaint(data)).toMatchObject({
        fillEnabled: false,
        stroke: data.fill,
        strokeWidth: 2,
    });
    expect(textEffectLayers(data)).toEqual([
        expect.objectContaining({ x: 9, y: 0, fill: '#abcdef' }),
    ]);
});

test('неон сочетает светлую середину с двумя радиусами свечения', () => {
    const data = text({ neonEnabled: true, neonBlur: 30 });
    expect(foregroundTextPaint(data).fill).toBe('#ffffff');
    expect(textEffectLayers(data).map((layer) => layer.shadowBlur)).toEqual([30, 12]);
});

test('искажение разносит два цветных канала в противоположные стороны', () => {
    const data = text({ glitchEnabled: true, glitchDistance: 7, glitchAngle: 0 });
    const layers = textEffectLayers(data);
    expect(layers.map((layer) => layer.x)).toEqual([7, -7]);
    expect(layers.map((layer) => layer.fill)).toEqual(['#00ffff', '#ff00aa']);
    expect(foregroundTextPaint(data).fill).toBe(data.fill);
});

test('эффекты не меняют исходные настройки и число проходов ограничено', () => {
    const data = text({
        hollowEnabled: true,
        glowEnabled: true,
        echoEnabled: true,
        echoCount: 8,
        spliceEnabled: true,
        neonEnabled: true,
        glitchEnabled: true,
    });
    const original = structuredClone(data);
    expect(textEffectLayers(data)).toHaveLength(14);
    expect(foregroundTextPaint(data).fillEnabled).toBe(false);
    expect(data).toEqual(original);
});
