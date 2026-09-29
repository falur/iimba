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
    projectsPlugin,
    stockPlugin,
    textPlugin,
    type EditorDocument,
    type EditorPlugin,
} from '@iimba/image-editor';
import { createGenerationsAdapter } from './image-editor/adapter';
import { createGalleryAdapter } from './image-editor/gallery-adapter';
import { createProjectsAdapter } from './image-editor/projects-adapter';
import { createStockAdapter } from './image-editor/stock-adapter';
import type { MountSettings, MountSourceImage } from './image-editor/settings';
import { readMountSettings } from './image-editor/settings';
import { registerEditorNavigation } from './image-editor/navigation';

/** Имя стокового источника: им названа вкладка и подписано происхождение картинок. */
const STOCK_SOURCE_NAME = 'Pixabay';

/** Адрес источника для строки о происхождении картинок. */
const STOCK_SOURCE_URL = 'https://pixabay.com';

/**
 * Скрипт раздела редактора: читает настройки монтирования с контейнера
 * и вызывает `createEditor` с составом плагинов и адаптером данных.
 * Ни правил генерации, ни знаний о сцене здесь нет — они в пакете и в контуре.
 */
const stopNavigation = registerEditorNavigation(document, (container) => {
    const settings = readMountSettings(container);

    return createEditor(container, {
        plugins: pluginsOf(settings),
        document: documentOf(settings.sourceImage),
        // Сцену держат проекты, поэтому черновик браузера выключен передачей
        // пустого хранилища: иначе одна и та же работа лежала бы в двух местах
        // сразу, и было бы неясно, какое из них источник истины. Сам код
        // черновика остаётся в пакете возможностью для встраивания без сервера.
        draftStorage: null,
    });
});

if (import.meta.hot) {
    import.meta.hot.dispose(stopNavigation);
}

/** Состав плагинов по их именам из настроек монтирования. */
function pluginsOf(settings: MountSettings): EditorPlugin[] {
    const csrfToken = document.querySelector<HTMLMetaElement>('meta[name="csrf-token"]')?.content ?? '';

    const factories: Record<string, () => EditorPlugin> = {
        projects: () =>
            projectsPlugin({
                adapter: createProjectsAdapter({ csrfToken }),
                imageImport: { adapter: createGalleryAdapter({ csrfToken }) },
                newProjectName: settings.newProjectName ?? undefined,
            }),
        generations: () => generationsPlugin({
            adapter: createGenerationsAdapter({ csrfToken }),
            editAdapter: createGenerationsAdapter({ csrfToken, mode: 'image_edit' }),
            galleryAdapter: createGalleryAdapter({ csrfToken }),
            onTopUp: () => window.dispatchEvent(new CustomEvent('iimba:open-top-up')),
        }),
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
 * исходную генерацию первым объектом холста, и из этого документа плагин
 * проектов заводит новый проект; без неё документ выбирают проекты — они
 * открывают самую свежую работу пользователя.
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
