import { resizeCanvas } from '../core/commands.ts';
import type { EditorPlugin } from '../core/plugins.ts';
import { button, element, field, input } from '../shell/elements.ts';
import type { CanvasPreset } from './support/canvas-presets.ts';
import { defaultCanvasPresets, normalizeCanvasSize } from './support/canvas-presets.ts';

export type CanvasSizeOptions = {
    /** Готовые размеры, которые видит пользователь. */
    readonly presets?: readonly CanvasPreset[];
};

/**
 * Плагин размера холста: готовые размеры, произвольные стороны и фон.
 * Смена размера объекты не двигает — они остаются на прежних местах сцены.
 */
export function canvasSizePlugin(options: CanvasSizeOptions = {}): EditorPlugin {
    const presets = options.presets ?? defaultCanvasPresets;

    return {
        id: 'холст',
        setup(context) {
            context.registry.registerPanel({
                id: 'холст',
                title: 'Холст',
                order: -10,
                render() {
                    const panel = element('div');
                    const canvas = context.store.getDocument().canvas;

                    const presetList = element('div', { className: 'mb-3 flex flex-col gap-1' });

                    for (const preset of presets) {
                        presetList.append(
                            button(preset.title, () => {
                                apply(preset.width, preset.height);
                            }),
                        );
                    }

                    const width = input('number', String(canvas.width), (value) => {
                        apply(Number(value), Number(height.value));
                    });
                    const height = input('number', String(canvas.height), (value) => {
                        apply(Number(width.value), Number(value));
                    });
                    const background = input('color', canvas.background, (value) => {
                        context.store.transact((document) =>
                            resizeCanvas(document, { background: value }),
                        );
                    });

                    function apply(nextWidth: number, nextHeight: number): void {
                        const size = normalizeCanvasSize(nextWidth, nextHeight);

                        width.value = String(size.width);
                        height.value = String(size.height);

                        context.store.transact((document) => resizeCanvas(document, size));
                        context.view.fit();
                    }

                    panel.append(
                        presetList,
                        field('Ширина, точек', width),
                        field('Высота, точек', height),
                        field('Фон', background),
                        element('p', {
                            className: 'mt-2 text-xs text-slate-400',
                            text: 'Смена размера холста не двигает объекты сцены.',
                        }),
                    );

                    return panel;
                },
            });
        },
    };
}
