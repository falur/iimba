import {
    canvasSizePlugin,
    createEditor,
    drawingPlugin,
    exportPlugin,
    generationsPlugin,
    imagePlugin,
    layersPlugin,
    stockPlugin,
    textPlugin,
} from '../src/index';
import { stubGenerationsAdapter } from './stub-adapter';
import { stubGalleryAdapter } from './stub-gallery-adapter';
import { stubStockAdapter } from './stub-stock-adapter';

// Песочница запускает редактор в отрыве от приложения: пакет проверяется
// собственными командами из собственного каталога, без Laravel и без раздела.
// Состав плагинов здесь тот же, что в разделе; генерации, галерея и сток
// работают на заглушках адаптеров — настоящие адаптеры даёт приложение.
const container = document.querySelector<HTMLElement>('#image-editor');

if (container !== null) {
    createEditor(container, {
        plugins: [
            generationsPlugin({ adapter: stubGenerationsAdapter(), pollIntervalMs: 1500 }),
            textPlugin(),
            drawingPlugin(),
            imagePlugin({ adapter: stubGalleryAdapter() }),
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
