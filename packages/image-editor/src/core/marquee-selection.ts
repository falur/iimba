import type { SceneObject } from './document';
import type { Bounds } from './snapping';
import type { Point } from './viewport';

function intersection(a: Bounds, b: Bounds): Bounds | null {
    const x = Math.max(a.x, b.x),
        y = Math.max(a.y, b.y);
    const width = Math.min(a.x + a.width, b.x + b.width) - x;
    const height = Math.min(a.y + a.height, b.y + b.height) - y;
    return width > 0 && height > 0 ? { x, y, width, height } : null;
}

/** Части прямоугольника, не закрытые расположенным выше слоем. */
function subtract(area: Bounds, cover: Bounds): Bounds[] {
    const hit = intersection(area, cover);
    if (!hit) return [area];
    return [
        { x: area.x, y: area.y, width: area.width, height: hit.y - area.y },
        {
            x: area.x,
            y: hit.y + hit.height,
            width: area.width,
            height: area.y + area.height - hit.y - hit.height,
        },
        { x: area.x, y: hit.y, width: hit.x - area.x, height: hit.height },
        {
            x: hit.x + hit.width,
            y: hit.y,
            width: area.x + area.width - hit.x - hit.width,
            height: hit.height,
        },
    ].filter((part) => part.width > 0 && part.height > 0);
}

/** Рамка выбирает доступные сверху области, исключая слои под началом жеста. */
export function selectByMarquee(
    objects: readonly SceneObject[],
    box: Bounds,
    start: Point,
): string[] {
    const covers: Bounds[] = [];
    const selected: string[] = [];
    for (const object of [...objects].reverse()) {
        if (!object.isVisible || object.opacity === 0) continue;
        const area = intersection(box, object);
        if (!area) continue;
        const containsStart =
            start.x >= object.x &&
            start.x <= object.x + object.width &&
            start.y >= object.y &&
            start.y <= object.y + object.height;
        if (!object.isLocked && !containsStart) {
            let visible = [area];
            for (const cover of covers) {
                visible = visible.flatMap((part) => subtract(part, cover));
                if (visible.length === 0) break;
            }
            if (visible.length > 0) selected.push(object.id);
        }
        covers.push(area);
    }
    return selected.reverse();
}
