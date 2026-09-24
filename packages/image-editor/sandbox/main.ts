import {
    canvasSizePlugin,
    createEditor,
    drawingPlugin,
    exportPlugin,
    generationsPlugin,
    imagePlugin,
    layersPlugin,
    projectsPlugin,
    stockPlugin,
    textPlugin,
} from '../src/index';
import { stubGenerationsAdapter } from './stub-adapter';
import { stubGalleryAdapter } from './stub-gallery-adapter';
import { stubProjectsAdapter } from './stub-projects-adapter';
import { stubStockAdapter } from './stub-stock-adapter';

// Песочница запускает редактор в отрыве от приложения: пакет проверяется
// собственными командами из собственного каталога, без Laravel и без раздела.
// Состав плагинов здесь тот же, что в разделе; проекты, генерации, галерея
// и сток работают на заглушках адаптеров — настоящие адаптеры даёт приложение.
const container = document.querySelector<HTMLElement>('#image-editor');

if (container !== null) {
    const gallery = stubGalleryAdapter();
    createEditor(container, {
        // Сцену держат проекты, поэтому черновик браузера выключен: иначе одна
        // и та же работа лежала бы в двух местах сразу.
        draftStorage: null,
        plugins: [
            projectsPlugin({ adapter: stubProjectsAdapter(), imageImport: { adapter: gallery } }),
            generationsPlugin({ adapter: stubGenerationsAdapter(), pollIntervalMs: 1500 }),
            textPlugin(),
            drawingPlugin(),
            imagePlugin({ adapter: gallery }),
            stockPlugin({
                adapter: stubStockAdapter(),
                sourceName: 'Сток',
                sourceUrl: 'https://example.test',
            }),
            layersPlugin(),
            canvasSizePlugin(),
            exportPlugin(),
        ],
    });
}
