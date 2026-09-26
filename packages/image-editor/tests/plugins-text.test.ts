import { createPinia, setActivePinia } from 'pinia';
import { beforeEach, expect, test } from 'vitest';
import { createEmptyDocument } from '../src/core/document';
import {
    BASIC_TEXT_PRESETS,
    TEXT_COMBINATIONS,
    createTextPresetObjects,
    insertTextPreset,
} from '../src/plugins/text/presets';
import { DEFAULT_TEXT_DATA } from '../src/plugins/text/text-object';
import { useDocumentStore } from '../src/stores/document-store';
import { useSelectionStore } from '../src/stores/selection-store';

beforeEach(() => {
    setActivePinia(createPinia());
});

test('базовые стили добавляют одиночные надписи с разной иерархией', () => {
    const canvas = createEmptyDocument().canvas;
    const objects = BASIC_TEXT_PRESETS.flatMap((preset) =>
        createTextPresetObjects(preset, canvas, DEFAULT_TEXT_DATA),
    );

    expect(objects).toHaveLength(3);
    expect(objects.map((object) => object.data.align)).toEqual(['center', 'center', 'center']);
    expect(objects.map((object) => object.data.fontSize)).toEqual([72, 42, 26]);
    expect(objects.map((object) => object.data.weight)).toEqual(['bold', 'bold', 'normal']);
    expect(new Set(objects.map((object) => object.id)).size).toBe(3);
});

test.each(TEXT_COMBINATIONS)('$title: сочетание добавляется и отменяется целиком', (preset) => {
    const document = useDocumentStore();
    const selection = useSelectionStore();

    insertTextPreset(preset, DEFAULT_TEXT_DATA, document, selection);
    const objects = document.document.objects;

    expect(objects.length).toBeGreaterThan(1);
    expect(objects).toHaveLength(preset.lines.length);
    expect(selection.selectedIds).toEqual(objects.map((object) => object.id));
    expect(objects.every((object) => object.type === 'text')).toBe(true);

    document.undo();
    expect(document.document.objects).toEqual([]);
    expect(document.canUndo).toBe(false);
    document.redo();
    expect(document.document.objects).toEqual(objects);
});

test('повторная вставка сочетания создаёт независимые слои', () => {
    const document = useDocumentStore();
    const selection = useSelectionStore();
    const preset = TEXT_COMBINATIONS[0]!;

    insertTextPreset(preset, DEFAULT_TEXT_DATA, document, selection);
    const first = [...selection.selectedIds];
    insertTextPreset(preset, DEFAULT_TEXT_DATA, document, selection);

    expect(selection.selectedIds.some((id) => first.includes(id))).toBe(false);
    expect(document.document.objects).toHaveLength(preset.lines.length * 2);
    document.undo();
    expect(document.document.objects.map((object) => object.id)).toEqual(first);
});

test.each([
    { width: 200, height: 1000 },
    { width: 1000, height: 120 },
])('сочетания помещаются на маленьком холсте %j', (size) => {
    const canvas = createEmptyDocument(size).canvas;

    for (const preset of TEXT_COMBINATIONS) {
        const objects = createTextPresetObjects(preset, canvas, DEFAULT_TEXT_DATA);

        for (const object of objects) {
            expect(object.x).toBeGreaterThanOrEqual(0);
            expect(object.y).toBeGreaterThanOrEqual(0);
            expect(object.x + object.width).toBeLessThanOrEqual(canvas.width);
            expect(object.y + object.height).toBeLessThanOrEqual(canvas.height);
            expect(object.data.fontSize).toBeGreaterThan(0);
        }
    }
});

test('пресеты сохраняют заданные цвет и семейство шрифта без изменения исходных настроек', () => {
    const defaults = { ...DEFAULT_TEXT_DATA, fill: '#ff0000', fontFamily: 'Arial' };
    const preset = BASIC_TEXT_PRESETS[0]!;
    const objects = createTextPresetObjects(preset, createEmptyDocument().canvas, defaults);

    expect(objects[0]?.data.fill).toBe('#ff0000');
    expect(objects[0]?.data.fontFamily).toBe('Arial');
    expect(defaults).toEqual({ ...DEFAULT_TEXT_DATA, fill: '#ff0000', fontFamily: 'Arial' });
});

test('оформление сочетания переносится в редактируемые слои независимо от настроек вставки', () => {
    const preset = TEXT_COMBINATIONS.find((item) => item.id === 'offer')!;
    const defaults = { ...DEFAULT_TEXT_DATA, fill: '#ff0000', fontFamily: 'Arial' };
    const objects = createTextPresetObjects(preset, createEmptyDocument().canvas, defaults);
    expect(objects[0]!.data.fontFamily).toBe('Oswald');
    expect(objects[0]!.data.fill).toBe('#663ae8');
    expect(objects[1]!.data.effects.hollowEnabled).toBe(true);
    expect(objects[1]!.data.effects.hollowColor).toBe('#663ae8');
    objects[1]!.data.effects.hollowColor = '#abcdef';
    expect(
        createTextPresetObjects(preset, createEmptyDocument().canvas, defaults)[1]!.data.effects
            .hollowColor,
    ).toBe('#663ae8');
    expect(DEFAULT_TEXT_DATA.effects.hollowEnabled).toBe(false);
});
