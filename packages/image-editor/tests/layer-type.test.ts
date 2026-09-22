import { expect, test } from 'vitest';
import { createSceneObject } from '../src/core/document';
import { layerTypeLabel } from '../src/plugins/layers/layer-type';
import { imageObjectType } from '../src/plugins/image/image-object';

test('тип слоя отличается от его имени и сохраняет происхождение генерации', () => {
    const type = imageObjectType(() => {});
    const data = type.parse(
        type.serialize({
            src: 'https://example.com/image.png',
            isCrossOrigin: true,
            origin: 'generation',
        }),
    );
    expect(
        layerTypeLabel(createSceneObject({ id: 'g', type: 'image', name: 'Моя надпись', data })),
    ).toBe('Генерация');
    expect(
        layerTypeLabel(createSceneObject({ id: 'i', type: 'image', data: { src: 'file.png' } })),
    ).toBe('Картинка');
    expect(layerTypeLabel(createSceneObject({ id: 't', type: 'text', data: {} }))).toBe('Текст');
    expect(layerTypeLabel(createSceneObject({ id: 'x', type: 'custom', data: null }))).toBe('Слой');
});
