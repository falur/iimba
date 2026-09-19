import { expect, test } from 'vitest';
import { TEXT_EFFECT_PRESETS, textEffectPresetChanges } from '../src/plugins/text/effect-presets';
import { DEFAULT_TEXT_DATA, parseTextData } from '../src/plugins/text/text-data';
import { addObject, updateObject } from '../src/core/commands';
import { createEmptyDocument, createSceneObject } from '../src/core/document';
import { createPinia, setActivePinia } from 'pinia';
import { useDocumentStore } from '../src/stores/document-store';

test.each(TEXT_EFFECT_PRESETS)(
    '$title: применяет валидный независимый набор, сохраняя текст и размер',
    (preset) => {
        const before = {
            ...DEFAULT_TEXT_DATA,
            text: 'Мой текст',
            fontFamily: 'Caveat',
            fontSize: 82,
            italic: true,
            effects: { ...DEFAULT_TEXT_DATA.effects, blurEnabled: true, blurRadius: 40 },
        };
        const after = { ...before, ...textEffectPresetChanges(preset) };
        expect(parseTextData(after)).toEqual(after);
        expect(after.text).toBe(before.text);
        expect(after.fontFamily).toBe(preset.fontFamily);
        expect(after.weight).toBe(preset.weight);
        expect(after.fontSize).toBe(before.fontSize);
        expect(after.italic).toBe(preset.italic ?? false);
        expect(after.effects.blurEnabled).toBe(false);
        after.effects.blurRadius = 31;
        expect(textEffectPresetChanges(preset).effects.blurRadius).toBe(5);
    },
);

test('смена готового эффекта отменяется и повторяется одним шагом', () => {
    setActivePinia(createPinia());
    const store = useDocumentStore();
    const object = createSceneObject({
        id: 'text',
        type: 'text',
        x: 10,
        y: 20,
        width: 400,
        height: 100,
        data: DEFAULT_TEXT_DATA,
    });
    store.apply(() => addObject(createEmptyDocument(), object));
    const before = store.document;
    store.apply((document) =>
        updateObject(document, object.id, {
            data: { ...DEFAULT_TEXT_DATA, ...textEffectPresetChanges(TEXT_EFFECT_PRESETS[0]!) },
        }),
    );
    const after = store.document;
    store.undo();
    expect(store.document).toEqual(before);
    store.redo();
    expect(store.document).toEqual(after);
});

test('толщина эффектов масштабируется относительно размера текста', () => {
    const preset = TEXT_EFFECT_PRESETS[0]!;
    expect(textEffectPresetChanges(preset, 36).effects.hollowWidth).toBe(1);
    expect(textEffectPresetChanges(preset, 144).effects.hollowWidth).toBe(2.6);
});
