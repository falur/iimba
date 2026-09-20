import '@iimba/image-editor/styles.css';
import {
    canvasSizePlugin,
    createEditor,
    createSceneObject,
    createEmptyDocument,
    drawingPlugin,
    exportPlugin,
    generationsPlugin,
    imagePlugin,
    layersPlugin,
    stockPlugin,
    textPlugin,
    type EditorDocument,
    type EditorPlugin,
} from '@iimba/image-editor';
import { createGenerationsAdapter } from './image-editor/adapter';
import { createGalleryAdapter } from './image-editor/gallery-adapter';
import { createStockAdapter } from './image-editor/stock-adapter';
import type { MountSettings, MountSourceImage } from './image-editor/settings';
import { readMountSettings } from './image-editor/settings';

/** Имя стокового источника: им названа вкладка и подписано происхождение картинок. */
const STOCK_SOURCE_NAME = 'Pixabay';

/** Адрес источника для строки о происхождении картинок. */
const STOCK_SOURCE_URL = 'https://pixabay.com';

/**
 * Скрипт раздела редактора: читает настройки монтирования с контейнера
 * и вызывает `createEditor` с составом плагинов и адаптером данных.
 * Ни правил генерации, ни знаний о сцене здесь нет — они в пакете и в контуре.
 */
const container = document.querySelector<HTMLElement>('[data-image-editor]');

if (container !== null) {
    const settings = readMountSettings(container);

    createEditor(container, {
        plugins: pluginsOf(settings),
        document: documentOf(settings.sourceImage),
    });
}

/** Состав плагинов по их именам из настроек монтирования. */
function pluginsOf(settings: MountSettings): EditorPlugin[] {
    const csrfToken = document.querySelector<HTMLMetaElement>('meta[name="csrf-token"]')?.content ?? '';

    const factories: Record<string, () => EditorPlugin> = {
        generations: () => generationsPlugin({ adapter: createGenerationsAdapter({ csrfToken }) }),
        text: () => textPlugin(),
        draw: () => drawingPlugin(),
        image: () => imagePlugin({ adapter: createGalleryAdapter({ csrfToken }) }),
        stock: () =>
            stockPlugin({
                adapter: createStockAdapter({ csrfToken }),
                sourceName: STOCK_SOURCE_NAME,
                sourceUrl: STOCK_SOURCE_URL,
            }),
        layers: () => layersPlugin(),
        canvas_size: () => canvasSizePlugin(),
        export: () => exportPlugin(),
    };

    return settings.plugins
        .map((name) => factories[name])
        .filter((factory): factory is () => EditorPlugin => factory !== undefined)
        .map((factory) => factory());
}

/**
 * Документ, с которого начинается работа. Приход из истории изображений кладёт
 * исходную генерацию первым объектом холста; без неё черновик прошлого захода
 * предлагается редактором самим.
 */
function documentOf(sourceImage: MountSourceImage | null): EditorDocument | undefined {
    if (sourceImage === null) {
        return undefined;
    }

    const width = sourceImage.width ?? 1024;
    const height = sourceImage.height ?? 1024;

    return {
        ...createEmptyDocument({ width, height }),
        objects: [
            createSceneObject({
                id: 'source-image',
                type: 'image',
                // Изображение лежит в объектном хранилище, то есть на другом
                // домене: без разрешения стороннего источника браузер запретит
                // снимок холста с ним.
                data: { src: sourceImage.url, isCrossOrigin: true },
                name: 'Исходное изображение',
                x: 0,
                y: 0,
                width,
                height,
            }),
        ],
    };
}
