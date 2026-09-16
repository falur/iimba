import type { EditorPlugin } from '../core/plugins.ts';
import { button, element, field, input, select } from '../shell/elements.ts';
import type { ExportFormat, ExportLimits, ExportSettings } from './support/export-file.ts';
import {
    defaultExportFormats,
    defaultMaxExportScale,
    exportFileName,
    normalizeExportSettings,
} from './support/export-file.ts';

export type ExportPluginOptions = ExportLimits;

const formatTitles: Record<ExportFormat, string> = {
    png: 'PNG — без потерь, с прозрачностью',
    jpeg: 'JPEG — меньше вес, без прозрачности',
};

/**
 * Плагин экспорта: снимает холст без служебного слоя и выделения и отдаёт файл
 * на скачивание. Форматы, предел масштаба и основа имени задаются настройками плагина.
 */
export function exportPlugin(options: ExportPluginOptions = {}): EditorPlugin {
    const formats = options.formats ?? defaultExportFormats;
    const maxScale = options.maxScale ?? defaultMaxExportScale;

    return {
        id: 'экспорт',
        setup(context) {
            let settings: ExportSettings = normalizeExportSettings({}, options);

            function download(): void {
                const canvas = context.store.getDocument().canvas;
                let dataUrl: string;

                try {
                    dataUrl = context.view.exportImage(settings);
                } catch (error) {
                    context.events.emit('editor:notice', { message: describeFailure(error) });

                    return;
                }

                const link = element('a', { className: 'hidden' });

                link.href = dataUrl;
                link.download = exportFileName(settings.format, new Date(), options);
                context.view.getOverlayElement().append(link);
                link.click();
                link.remove();

                context.events.emit('editor:notice', {
                    message: `Файл «${link.download}» готов: ${Math.round(canvas.width * settings.scale)}×${Math.round(canvas.height * settings.scale)} точек.`,
                });
            }

            context.registry.registerPanel({
                id: 'экспорт',
                title: 'Экспорт',
                order: 20,
                render() {
                    const panel = element('div');
                    const quality = field(
                        'Качество JPEG',
                        input('number', String(settings.quality), (value) => {
                            settings = normalizeExportSettings(
                                { ...settings, quality: Number(value) },
                                options,
                            );
                            refresh();
                        }),
                    );

                    const format = select(
                        formats.map((item) => ({ value: item, title: formatTitles[item] })),
                        settings.format,
                        (value) => {
                            settings = normalizeExportSettings(
                                { ...settings, format: value as ExportFormat },
                                options,
                            );
                            refresh();
                        },
                    );

                    const scale = select(
                        scaleChoices(maxScale).map((item) => ({
                            value: String(item),
                            title: `×${item}`,
                        })),
                        String(settings.scale),
                        (value) => {
                            settings = normalizeExportSettings(
                                { ...settings, scale: Number(value) },
                                options,
                            );
                            refresh();
                        },
                    );

                    const size = element('p', { className: 'mt-2 text-xs text-slate-400' });

                    function refresh(): void {
                        const canvas = context.store.getDocument().canvas;

                        quality.hidden = settings.format !== 'jpeg';
                        size.textContent = `Файл получится ${Math.round(canvas.width * settings.scale)}×${Math.round(canvas.height * settings.scale)} точек.`;
                    }

                    panel.append(
                        field('Формат', format),
                        field('Масштаб', scale),
                        quality,
                        button('Скачать', download),
                        size,
                    );

                    refresh();

                    return panel;
                },
            });
        },
    };
}

/**
 * Объясняет пользователю неудавшийся снимок. Запрет браузера на чужое изображение
 * приходит отдельной ошибкой безопасности, остальные причины говорят сами за себя.
 */
function describeFailure(error: unknown): string {
    if (error instanceof DOMException && error.name === 'SecurityError') {
        return 'Снимок холста не получился: одно из изображений загружено без разрешения стороннего источника.';
    }

    return error instanceof Error
        ? `Снимок холста не получился. ${error.message}`
        : 'Снимок холста не получился.';
}

/** Кратности, которые плагин предлагает в пределах объявленного максимума. */
function scaleChoices(maxScale: number): readonly number[] {
    return [0.5, 1, 2, 3, 4, 6, 8].filter((value) => value <= maxScale);
}
