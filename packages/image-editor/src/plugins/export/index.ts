import { Download } from '@lucide/vue';
import { h, reactive } from 'vue';
import type { EditorContext, EditorPlugin } from '../../core/plugins';
import { downloadBlob } from './download';
import ExportPanel from './ExportPanel.vue';
import { exportFileName } from './naming';
import type { ExportFormat, ExportScaleLimits, ExportSettings } from './settings';
import {
    DEFAULT_EXPORT_FORMATS,
    DEFAULT_MAX_EXPORT_SCALE,
    DEFAULT_MIN_EXPORT_SCALE,
    clampExportQuality,
    clampExportScale,
    resolveExportFormat,
} from './settings';

/** Настройки плагина экспорта. */
export interface ExportPluginOptions {
    /** Форматы, между которыми выбирает пользователь. */
    readonly formats?: readonly ExportFormat[];
    /** Пределы масштаба снимка. */
    readonly minScale?: number;
    readonly maxScale?: number;
    /** Что выбрано при открытии редактора. */
    readonly defaultFormat?: ExportFormat;
    readonly defaultScale?: number;
    readonly defaultQuality?: number;
    /** Начало имени скачиваемого файла. */
    readonly fileNamePrefix?: string;
    /** Место вкладки в ленте и действия в тулбаре. */
    readonly order?: number;
}

/**
 * Снимок холста в файл: формат, масштаб и качество выбирает пользователь,
 * а их пределы задаёт этот плагин — в ядре их нет. Служебный слой и выделение
 * в снимок не попадают: их прячет сам редактор перед снимком.
 */
export function exportPlugin(options: ExportPluginOptions = {}): EditorPlugin {
    const formats = options.formats ?? DEFAULT_EXPORT_FORMATS;
    const scaleLimits: ExportScaleLimits = {
        min: options.minScale ?? DEFAULT_MIN_EXPORT_SCALE,
        max: options.maxScale ?? DEFAULT_MAX_EXPORT_SCALE,
    };
    const prefix = options.fileNamePrefix ?? 'изображение';

    const settings = reactive<ExportSettings>({
        format: resolveExportFormat(options.defaultFormat ?? 'png', formats),
        scale: clampExportScale(options.defaultScale ?? 1, scaleLimits),
        quality: clampExportQuality(options.defaultQuality ?? 0.92),
    });

    return {
        id: 'export',
        setup(context: EditorContext) {
            const download = async (): Promise<void> => {
                try {
                    const blob = await context.exportImage({
                        format: settings.format,
                        scale: clampExportScale(settings.scale, scaleLimits),
                        quality: clampExportQuality(settings.quality),
                    });

                    downloadBlob(blob, exportFileName(prefix, settings.format));
                } catch {
                    context.notify(
                        'Снимок холста не получился. Если на холсте есть изображение из хранилища,' +
                            ' браузер мог запретить снимок.',
                    );
                }
            };

            context.registerPanelTab({
                id: 'export',
                title: 'Скачать',
                icon: Download,
                order: options.order ?? 50,
                panel: () =>
                    h(ExportPanel, {
                        settings,
                        formats,
                        scaleLimits,
                        onDownload: () => {
                            void download();
                        },
                    }),
            });

            context.registerToolbarAction({
                id: 'export-download',
                title: 'Скачать изображение',
                icon: Download,
                order: options.order ?? 50,
                run: download,
            });
        },
    };
}

export type { ExportFormat, ExportScaleLimits, ExportSettings } from './settings';
export {
    DEFAULT_EXPORT_FORMATS,
    DEFAULT_MAX_EXPORT_SCALE,
    DEFAULT_MIN_EXPORT_SCALE,
    MAX_EXPORT_QUALITY,
    MIN_EXPORT_QUALITY,
    clampExportQuality,
    clampExportScale,
    resolveExportFormat,
} from './settings';
export { exportFileExtension, exportFileName } from './naming';
export { downloadBlob } from './download';
