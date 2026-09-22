import { expect, test } from 'vitest';
import {
    DEFAULT_ACCEPTED_TYPES,
    DEFAULT_MAX_BYTES,
    checkImageFile,
    fitImageToCanvas,
    placeImageAt,
} from '../src/plugins/image';

const rules = { acceptedTypes: DEFAULT_ACCEPTED_TYPES, maxBytes: DEFAULT_MAX_BYTES };

const canvas = { width: 1000, height: 1000 };

test('изображение вписывается в холст целиком и встаёт по центру', () => {
    expect(fitImageToCanvas({ width: 2000, height: 1000 }, canvas, 'contain')).toEqual({
        x: 0,
        y: 250,
        width: 1000,
        height: 500,
    });
});

test('изображение заполняет холст и выходит за его края', () => {
    expect(fitImageToCanvas({ width: 2000, height: 1000 }, canvas, 'cover')).toEqual({
        x: -500,
        y: 0,
        width: 2000,
        height: 1000,
    });
});

test('мелкое изображение при вписывании увеличивается до холста', () => {
    expect(fitImageToCanvas({ width: 100, height: 100 }, canvas, 'contain')).toEqual({
        x: 0,
        y: 0,
        width: 1000,
        height: 1000,
    });
});

test('изображение без сторон занимает холст целиком', () => {
    expect(fitImageToCanvas({ width: 0, height: 0 }, canvas)).toEqual({
        x: 0,
        y: 0,
        width: 1000,
        height: 1000,
    });
});

test('положенное на холст изображение встаёт серединой под указатель', () => {
    expect(placeImageAt({ width: 200, height: 100 }, canvas, { x: 400, y: 300 })).toEqual({
        x: 300,
        y: 250,
        width: 200,
        height: 100,
    });
});

test('крупное изображение при вставке уменьшается до холста, мелкое остаётся как есть', () => {
    expect(placeImageAt({ width: 4000, height: 2000 }, canvas, { x: 500, y: 500 })).toEqual({
        x: 0,
        y: 250,
        width: 1000,
        height: 500,
    });
    expect(placeImageAt({ width: 50, height: 50 }, canvas, { x: 100, y: 100 }).width).toBe(50);
});

test('файл подходящего типа и размера принимается', () => {
    expect(checkImageFile({ name: 'кот.png', type: 'image/png', size: 1024 }, rules)).toEqual({
        isAccepted: true,
    });
});

test('файл чужого типа отклоняется с перечнем допустимых', () => {
    const check = checkImageFile({ name: 'ролик.mp4', type: 'video/mp4', size: 1024 }, rules);

    expect(check.isAccepted).toBe(false);
    expect(check.isAccepted === false ? check.reason : '').toContain('JPEG, PNG и WEBP');
});

test('слишком большой файл отклоняется с названным пределом', () => {
    const check = checkImageFile(
        { name: 'кот.png', type: 'image/png', size: DEFAULT_MAX_BYTES + 1 },
        rules,
    );

    expect(check.isAccepted).toBe(false);
    expect(check.isAccepted === false ? check.reason : '').toContain('100 МБ');
});
