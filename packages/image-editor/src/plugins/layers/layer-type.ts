import type { SceneObject } from '../../core/document';

export function layerTypeLabel(object: SceneObject): string {
    if (object.type === 'text') return 'Текст';
    if (object.type === 'image') {
        const data = object.data;
        return typeof data === 'object' &&
            data !== null &&
            'origin' in data &&
            data.origin === 'generation'
            ? 'Генерация'
            : 'Картинка';
    }
    return 'Слой';
}
