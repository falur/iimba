import { expect, test } from 'vitest';
import {
    DEFAULT_TEXT_DATA,
    DEFAULT_TEXT_EFFECTS,
    parseTextData,
    displayText,
    resizeTextData,
    textFontStyle,
    textDecoration,
    textCurvePath,
} from '../src/plugins/text/text-data';
import { DEFAULT_FONTS } from '../src/plugins/text/fonts';
import { textObjectType } from '../src/plugins/text/text-object';
import { serializeDocument, deserializeDocument } from '../src/core/serialization';
import { createEmptyDocument, createSceneObject } from '../src/core/document';
import { SceneObjectTypeRegistry } from '../src/core/object-types';
import { createPinia } from 'pinia';
import { useDocumentStore } from '../src/stores/document-store';

test('Roboto по умолчанию и 32 разных семейств для кириллицы и латиницы', () => {
    expect(DEFAULT_TEXT_DATA.fontFamily).toBe('Roboto');
    expect(DEFAULT_FONTS).toHaveLength(32);
    expect(new Set(DEFAULT_FONTS).size).toBe(32);
});

test('старый черновик получает отключённые эффекты и сохраняет прежний шрифт', () => {
    const data = parseTextData({
        text: 'Привет Hello',
        fontFamily: 'Georgia, serif',
        fontSize: 42,
    });
    expect(data?.fontFamily).toBe('Georgia, serif');
    expect(data?.fontSize).toBe(42);
    expect(data?.effects).toEqual(DEFAULT_TEXT_EFFECTS);
    expect(data?.italic).toBe(false);
    expect(data?.uppercase).toBe(false);
});

test('исходный регистр возвращается без потери текста и работает с ё', () => {
    const data = { ...DEFAULT_TEXT_DATA, text: 'Ёж и Hello!', uppercase: true };
    expect(displayText(data)).toBe('ЁЖ И HELLO!');
    expect(displayText({ ...data, uppercase: false })).toBe('Ёж и Hello!');
    expect(data.text).toBe('Ёж и Hello!');
});

test('начертания и декорации сочетаются независимо', () => {
    const data = {
        ...DEFAULT_TEXT_DATA,
        weight: 'bold' as const,
        italic: true,
        underline: true,
        strikethrough: true,
    };
    expect(textFontStyle(data)).toBe('italic bold');
    expect(textDecoration(data)).toBe('underline line-through');
    expect(textFontStyle(DEFAULT_TEXT_DATA)).toBe('normal');
    expect(textDecoration(DEFAULT_TEXT_DATA)).toBe('');
});

test('угловое масштабирование меняет шрифт и сохраняет содержимое и эффекты', () => {
    const data = {
        ...DEFAULT_TEXT_DATA,
        effects: { ...DEFAULT_TEXT_EFFECTS, strokeEnabled: true },
    };
    const changed = resizeTextData(data, 1.5);
    expect(changed.fontSize).toBe(72);
    expect(data.fontSize).toBe(48);
    expect(changed.text).toBe(data.text);
    expect(changed.effects).toEqual(data.effects);
    expect(resizeTextData(data, 0).fontSize).toBe(1);
    expect(resizeTextData(data, Infinity).fontSize).toBe(48);
});

test('повреждённые числовые настройки не проходят в отрисовку', () => {
    const data = parseTextData({
        text: 'Текст',
        fontSize: NaN,
        effects: {
            blurRadius: Infinity,
            curveAmount: -900,
            strokeWidth: -3,
            backgroundOpacity: 3,
            shadowOffsetX: -900,
            shadowOffsetY: NaN,
        },
    });
    expect(data?.fontSize).toBe(48);
    expect(data?.effects.blurRadius).toBe(DEFAULT_TEXT_EFFECTS.blurRadius);
    expect(data?.effects.curveAmount).toBe(-100);
    expect(data?.effects.strokeWidth).toBe(0);
    expect(data?.effects.backgroundOpacity).toBe(1);
    expect(data?.effects.shadowOffsetX).toBe(-100);
    expect(data?.effects.shadowOffsetY).toBe(DEFAULT_TEXT_EFFECTS.shadowOffsetY);
    expect(parseTextData({ text: 3 })).toBeNull();
});

test('выключение эффекта сохраняет его параметры', () => {
    const data = parseTextData({
        ...DEFAULT_TEXT_DATA,
        effects: {
            ...DEFAULT_TEXT_EFFECTS,
            shadowEnabled: false,
            shadowOffsetX: 37,
            shadowColor: '#123456',
        },
    });
    expect(data?.effects.shadowEnabled).toBe(false);
    expect(data?.effects.shadowOffsetX).toBe(37);
    expect(data?.effects.shadowColor).toBe('#123456');
});

test('круговая дуга симметрична и сохраняет длину строки в обоих направлениях', () => {
    for (const amount of [1, 43, 100, -43, -100]) {
        const path = textCurvePath(400, amount, 40).split(' ');
        const start = Number(path[1]);
        const end = Number(path[9]);
        const radius = Number(path[4]);
        expect(start + end).toBeCloseTo(400);
        expect((radius * Math.abs(amount) * Math.PI) / 100).toBeCloseTo(400);
        expect(path[2]).toBe(path[10]);
        expect(path[8]).toBe(amount > 0 ? '1' : '0');
    }
    expect(textCurvePath(400, 0, 40)).toBe('M 0 40 L 400 40');
    expect(textCurvePath(0, 50, 40)).toBe('M 0 40 L 0 40');
});

test('полный набор оформления переживает сохранение и открытие документа', () => {
    const registry = new SceneObjectTypeRegistry();
    registry.register(textObjectType(useDocumentStore(createPinia())));
    const data = {
        ...DEFAULT_TEXT_DATA,
        text: 'Привет Hello',
        italic: true,
        underline: true,
        strikethrough: true,
        uppercase: true,
        effects: {
            ...DEFAULT_TEXT_EFFECTS,
            blurEnabled: true,
            curveEnabled: true,
            strokeEnabled: true,
            backgroundEnabled: true,
            shadowEnabled: true,
            hollowEnabled: true,
            glowEnabled: true,
            echoEnabled: true,
            echoCount: 5,
            spliceEnabled: true,
            neonEnabled: true,
            glitchEnabled: true,
            glitchDistance: 12,
            curveAmount: -35,
            backgroundPadding: 24,
            shadowOffsetX: -7,
        },
    };
    const document = {
        ...createEmptyDocument(),
        objects: [createSceneObject({ id: 'styled', type: 'text', width: 500, height: 100, data })],
    };
    const serialized = serializeDocument(document, registry);
    const restored = deserializeDocument(serialized, registry);
    expect(restored.document?.objects[0]?.data).toEqual(data);
});

test('новые эффекты выключены в старых документах, повреждённые параметры ограничены', () => {
    const legacy = parseTextData({ text: 'Старый текст' })!;
    for (const key of [
        'hollowEnabled',
        'glowEnabled',
        'echoEnabled',
        'spliceEnabled',
        'neonEnabled',
        'glitchEnabled',
    ] as const) {
        expect(legacy.effects[key]).toBe(false);
    }
    const changed = parseTextData({
        text: 'Текст',
        effects: {
            hollowWidth: -5,
            echoCount: 999,
            glowBlur: Infinity,
            echoOpacity: 4,
            glitchColorA: 'invalid',
            spliceAngle: -900,
            neonIntensity: -1,
        },
    })!;
    expect(changed.effects.hollowWidth).toBe(1);
    expect(changed.effects.echoCount).toBe(8);
    expect(changed.effects.glowBlur).toBe(DEFAULT_TEXT_EFFECTS.glowBlur);
    expect(changed.effects.echoOpacity).toBe(1);
    expect(changed.effects.glitchColorA).toBe(DEFAULT_TEXT_EFFECTS.glitchColorA);
    expect(changed.effects.spliceAngle).toBe(-180);
    expect(changed.effects.neonIntensity).toBe(0);
});
