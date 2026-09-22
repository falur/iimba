import { expect, test } from 'vitest';
import {
    applyImageColors,
    DEFAULT_IMAGE_APPEARANCE,
    IMAGE_FILTERS,
    IMAGE_MASKS,
    parseImageAppearance,
} from '../src/plugins/image/appearance';
import { imageObjectType } from '../src/plugins/image/image-object';
import { EditorCore } from '../src/core/editor-core';
import { createEmptyDocument, createSceneObject } from '../src/core/document';
import { updateObject } from '../src/core/commands';

test('старое изображение получает нейтральное оформление', () => {
    const type = imageObjectType(() => {});
    expect(type.parse({ src: '/old.png', isCrossOrigin: true })?.appearance).toEqual(
        DEFAULT_IMAGE_APPEARANCE,
    );
    expect(type.parse({})).toBeNull();
});

test('оформление и происхождение сохраняются после сериализации', () => {
    const type = imageObjectType(() => {});
    const appearance = parseImageAppearance({
        filter: 'ocean',
        intensity: 45,
        mask: 'heart',
        shadowEnabled: true,
        borderWidth: 8,
    });
    const data = {
        src: '/image.png',
        isCrossOrigin: true,
        origin: 'generation' as const,
        appearance,
    };
    expect(type.parse(type.serialize(data))).toEqual(data);
});

test('параметры ограничиваются безопасным диапазоном, неизвестные имена сбрасываются', () => {
    const result = parseImageAppearance({
        contrast: Infinity,
        brightness: 999,
        blur: -10,
        intensity: 200,
        shadowOpacity: -1,
        borderColor: 'red',
        mask: 'invalid',
        filter: 'invalid',
    });
    expect(result.contrast).toBe(0);
    expect(result.brightness).toBe(100);
    expect(result.blur).toBe(0);
    expect(result.intensity).toBe(100);
    expect(result.shadowOpacity).toBe(0);
    expect(result.borderColor).toBe('#ffffff');
    expect(result.mask).toBe('none');
    expect(result.filter).toBe('none');
});

test.each(IMAGE_FILTERS)(
    '$title: интенсивность ноль сохраняет исходные пиксели, полная меняет цвет и сохраняет альфа-канал',
    (filter) => {
        const original = new Uint8ClampedArray([82, 146, 204, 64, 210, 105, 37, 255]);
        const zero = new Uint8ClampedArray(original);
        applyImageColors(zero, { ...DEFAULT_IMAGE_APPEARANCE, filter: filter.id, intensity: 0 });
        expect(zero).toEqual(original);
        const full = new Uint8ClampedArray(original);
        applyImageColors(full, { ...DEFAULT_IMAGE_APPEARANCE, filter: filter.id });
        expect(full).not.toEqual(original);
        expect(full[3]).toBe(64);
        expect(full[7]).toBe(255);
    },
);

test('нейтральная коррекция не меняет цвет, монохром выравнивает каналы', () => {
    const pixels = new Uint8ClampedArray([10, 120, 230, 255]);
    applyImageColors(pixels, { ...DEFAULT_IMAGE_APPEARANCE });
    expect([...pixels]).toEqual([10, 120, 230, 255]);
    applyImageColors(pixels, { ...DEFAULT_IMAGE_APPEARANCE, filter: 'mono' });
    expect(pixels[0]).toBe(pixels[1]);
    expect(pixels[1]).toBe(pixels[2]);
});

test.each(IMAGE_MASKS)('$title: маска сохраняется и отменяется без изменения исходника', (mask) => {
    const object = createSceneObject({
        id: 'image',
        type: 'image',
        data: { src: '/image.png', isCrossOrigin: true },
    });
    const initial = { ...createEmptyDocument(), objects: [object] };
    const core = new EditorCore(initial);
    core.apply((document) =>
        updateObject(document, object.id, {
            data: { ...object.data, appearance: parseImageAppearance({ mask: mask.id }) },
        }),
    );
    const after = core.getDocument();
    core.undo();
    expect(core.getDocument()).toEqual(initial);
    core.redo();
    expect(core.getDocument()).toEqual(after);
});
