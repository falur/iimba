import { expect, test } from 'vitest';
import { createSceneObject } from '../src/core/document';
import { selectByMarquee } from '../src/core/marquee-selection';
const layer = (id: string, x = 10, width = 80) =>
    createSceneObject({ id, type: 'image', data: null, x, y: 10, width, height: 80 });
const box = { x: 0, y: 0, width: 100, height: 100 };
const start = { x: 0, y: 0 };
test('совпадающие слои: выделяется только верхний', () => {
    expect(selectByMarquee([layer('bottom'), layer('top')], box, start)).toEqual(['top']);
});
test('начало внутри фона не добавляет фон', () => {
    const background = { ...layer('background', 0, 100), y: 0, height: 100 };
    expect(selectByMarquee([background, layer('top')], box, start)).toEqual(['top']);
});
test('не выделяет слой, внутри которого начат жест, даже при выходе наружу', () => {
    expect(
        selectByMarquee(
            [layer('start'), layer('other', 100, 40)],
            { x: 20, y: 20, width: 150, height: 100 },
            { x: 20, y: 20 },
        ),
    ).toEqual(['other']);
});
test('несколько верхних слоёв вместе закрывают нижний', () => {
    expect(
        selectByMarquee(
            [layer('bottom'), layer('left', 10, 40), layer('right', 50, 40)],
            box,
            start,
        ),
    ).toEqual(['left', 'right']);
});
test('нижний доступен только если рамка захватывает его незакрытую часть', () => {
    const objects = [layer('bottom'), layer('top', 50, 40)];
    expect(selectByMarquee(objects, box, start)).toEqual(['bottom', 'top']);
    expect(
        selectByMarquee(objects, { x: 50, y: 0, width: 50, height: 100 }, { x: 50, y: 0 }),
    ).toEqual(['top']);
});
test('скрытые и полностью прозрачные слои не перекрывают, заблокированные не выбираются', () => {
    expect(
        selectByMarquee(
            [
                layer('bottom'),
                { ...layer('hidden'), isVisible: false },
                { ...layer('transparent'), opacity: 0 },
            ],
            box,
            start,
        ),
    ).toEqual(['bottom']);
    expect(
        selectByMarquee([layer('bottom'), { ...layer('locked'), isLocked: true }], box, start),
    ).toEqual([]);
});
