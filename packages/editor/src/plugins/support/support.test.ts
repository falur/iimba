import assert from 'node:assert/strict';
import { test } from 'node:test';

import { resizeCanvas } from '../../core/commands.ts';
import { addObject } from '../../core/commands.ts';
import { createDocument, createSceneObject } from '../../core/document.ts';
import { canvasSideLimits, normalizeCanvasSize } from './canvas-presets.ts';
import { defaultImageMaxBytes, formatBytes, rejectImageFile } from './image-file.ts';
import { fitIntoCanvas, placeOnCanvas } from './image-fitting.ts';
import { listedLayers, toDocumentIndex, toListIndex } from './layer-order.ts';

test('широкое изображение вписывается в холст по ширине и встаёт по центру', () => {
    const placement = fitIntoCanvas({ width: 2000, height: 1000 }, { width: 1000, height: 1000 });

    assert.deepEqual(placement, { x: 0, y: 250, width: 1000, height: 500 });
});

test('высокое изображение вписывается по высоте', () => {
    const placement = fitIntoCanvas({ width: 500, height: 2000 }, { width: 1000, height: 1000 });

    assert.deepEqual(placement, { x: 375, y: 0, width: 250, height: 1000 });
});

test('заполнение закрывает холст целиком и выходит за края', () => {
    const placement = fitIntoCanvas({ width: 2000, height: 1000 }, { width: 1000, height: 1000 }, 'cover');

    assert.equal(placement.width, 2000);
    assert.equal(placement.height, 1000);
    assert.equal(placement.x, -500);
    assert.equal(placement.y, 0);
});

test('изображение меньше холста не растягивается', () => {
    const placement = placeOnCanvas({ width: 200, height: 100 }, { width: 1000, height: 1000 });

    assert.deepEqual(placement, { x: 400, y: 450, width: 200, height: 100 });
});

test('изображение больше холста укладывается целиком', () => {
    const placement = placeOnCanvas({ width: 4000, height: 2000 }, { width: 1000, height: 1000 });

    assert.deepEqual(placement, { x: 0, y: 250, width: 1000, height: 500 });
});

test('изображение без размера занимает весь холст, а не рушит расчёт', () => {
    assert.deepEqual(fitIntoCanvas({ width: 0, height: 0 }, { width: 800, height: 600 }), {
        x: 0,
        y: 0,
        width: 800,
        height: 600,
    });
});

test('файл чужого типа не принимается, и причина называет принятые форматы', () => {
    const message = rejectImageFile({ name: 'схема.gif', type: 'image/gif', size: 1000 });

    assert.match(message ?? '', /схема\.gif/);
    assert.match(message ?? '', /JPEG, PNG и WEBP/);
});

test('файл сверх предела не принимается, и причина называет предел', () => {
    const message = rejectImageFile({
        name: 'снимок.png',
        type: 'image/png',
        size: defaultImageMaxBytes + 1,
    });

    assert.match(message ?? '', /больше 20 МБ/);
});

test('подходящий файл отказа не получает, а предел задаётся настройкой', () => {
    const file = { name: 'снимок.png', type: 'image/png', size: 5 * 1024 * 1024 };

    assert.equal(rejectImageFile(file), null);
    assert.match(rejectImageFile(file, { maxBytes: 1024 * 1024 }) ?? '', /больше 1 МБ/);
    assert.match(rejectImageFile(file, { types: ['image/webp'] }) ?? '', /принимает WEBP/);
});

test('размер файла показывается человеку в его единицах', () => {
    assert.equal(formatBytes(512), '512 Б');
    assert.equal(formatBytes(2048), '2 КБ');
    assert.equal(formatBytes(20 * 1024 * 1024), '20 МБ');
    assert.equal(formatBytes(1536 * 1024), '1.5 МБ');
});

test('список слоёв показывает документ в обратном порядке', () => {
    const objects = ['нижний', 'средний', 'верхний'];

    assert.deepEqual(listedLayers(objects), ['верхний', 'средний', 'нижний']);
    assert.equal(toListIndex(0, 3), 2);
    assert.equal(toListIndex(2, 3), 0);
});

test('перестановка строки списка переводится в номер документа и обратно', () => {
    const count = 4;

    for (let index = 0; index < count; index += 1) {
        assert.equal(toDocumentIndex(toListIndex(index, count), count), index);
    }

    assert.equal(toDocumentIndex(0, count), 3);
});

test('стороны холста прижимаются к допустимым пределам', () => {
    assert.deepEqual(normalizeCanvasSize(1080, 1920), { width: 1080, height: 1920 });
    assert.deepEqual(normalizeCanvasSize(0, -10), {
        width: canvasSideLimits.min,
        height: canvasSideLimits.min,
    });
    assert.deepEqual(normalizeCanvasSize(100000, Number.NaN), {
        width: canvasSideLimits.max,
        height: canvasSideLimits.min,
    });
    assert.deepEqual(normalizeCanvasSize(800.4, 600.6), { width: 800, height: 601 });
});

test('смена размера холста оставляет объекты на прежних местах сцены', () => {
    const document = addObject(
        createDocument({ width: 1024, height: 1024 }),
        createSceneObject({ id: 'картинка', type: 'image', payload: null, x: 100, y: 200, width: 300, height: 400 }),
    );

    const resized = resizeCanvas(document, normalizeCanvasSize(1920, 1080));

    assert.deepEqual(resized.canvas, { width: 1920, height: 1080, background: '#ffffff' });
    assert.deepEqual(
        resized.objects.map((object) => ({ x: object.x, y: object.y, width: object.width, height: object.height })),
        [{ x: 100, y: 200, width: 300, height: 400 }],
    );
});
