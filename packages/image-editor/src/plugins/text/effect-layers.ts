import type { TextObjectData } from './text-data';

/** Дополнительные проходы рисования одной надписи, от дальнего к ближнему. */
export interface TextEffectLayer {
    x: number;
    y: number;
    fill: string;
    fillEnabled: boolean;
    stroke: string;
    strokeWidth: number;
    opacity: number;
    shadowEnabled: boolean;
    shadowColor: string;
    shadowBlur: number;
    shadowOpacity: number;
    shadowOffsetX: number;
    shadowOffsetY: number;
}

export function effectOffset(distance: number, angle: number): { x: number; y: number } {
    const radians = (angle * Math.PI) / 180;
    return { x: Math.cos(radians) * distance, y: Math.sin(radians) * distance };
}

function layer(fill: string, changes: Partial<TextEffectLayer> = {}): TextEffectLayer {
    return {
        x: 0,
        y: 0,
        fill,
        fillEnabled: true,
        stroke: fill,
        strokeWidth: 0,
        opacity: 1,
        shadowEnabled: false,
        shadowColor: fill,
        shadowBlur: 0,
        shadowOpacity: 1,
        shadowOffsetX: 0,
        shadowOffsetY: 0,
        ...changes,
    };
}

export function textEffectLayers(data: TextObjectData): TextEffectLayer[] {
    const e = data.effects;
    const layers: TextEffectLayer[] = [];
    if (e.glowEnabled) {
        layers.push(
            layer(e.glowColor, {
                fillEnabled: !e.hollowEnabled,
                strokeWidth: e.hollowEnabled ? e.hollowWidth : 0,
                shadowEnabled: true,
                shadowBlur: e.glowBlur,
                opacity: e.glowOpacity,
            }),
        );
    }
    if (e.echoEnabled) {
        const offset = effectOffset(e.echoDistance, e.echoAngle);
        for (let index = e.echoCount; index > 0; index--) {
            layers.push(
                layer(e.echoColor, {
                    x: offset.x * index,
                    y: offset.y * index,
                    opacity: e.echoOpacity * (1 - (index - 1) / (e.echoCount + 1)),
                }),
            );
        }
    }
    if (e.spliceEnabled) {
        layers.push(layer(e.spliceColor, effectOffset(e.spliceDistance, e.spliceAngle)));
    }
    if (e.glitchEnabled) {
        const offset = effectOffset(e.glitchDistance, e.glitchAngle);
        layers.push(layer(e.glitchColorA, offset));
        layers.push(layer(e.glitchColorB, { x: -offset.x, y: -offset.y }));
    }
    if (e.neonEnabled) {
        for (const spread of [1, 0.4]) {
            layers.push(
                layer(e.neonColor, {
                    fillEnabled: !e.hollowEnabled,
                    strokeWidth: e.hollowEnabled
                        ? e.hollowWidth
                        : Math.max(1, data.fontSize * 0.025),
                    shadowEnabled: true,
                    shadowBlur: e.neonBlur * spread,
                    opacity: e.neonIntensity,
                }),
            );
        }
    }
    return layers;
}

/** Полый контур не закрашивает середину цветом холста: она действительно прозрачна. */
export function foregroundTextPaint(data: TextObjectData) {
    const e = data.effects;
    return {
        fill: e.neonEnabled ? '#ffffff' : data.fill,
        fillEnabled: !e.hollowEnabled && !e.spliceEnabled,
        stroke: e.hollowEnabled ? e.hollowColor : e.spliceEnabled ? data.fill : e.strokeColor,
        strokeWidth: e.hollowEnabled
            ? e.hollowWidth
            : e.spliceEnabled
              ? e.spliceWidth
              : e.strokeEnabled
                ? e.strokeWidth
                : 0,
    };
}
