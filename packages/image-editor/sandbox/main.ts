import {
    canvasSizePlugin,
    createEditor,
    drawingPlugin,
    exportPlugin,
    generationsPlugin,
    imagePlugin,
    layersPlugin,
    textPlugin,
} from '../src/index';
import { stubGenerationsAdapter } from './stub-adapter';
import { stubGalleryAdapter } from './stub-gallery-adapter';

// Песочница запускает редактор в отрыве от приложения: пакет проверяется
// собственными командами из собственного каталога, без Laravel и без раздела.
// Состав плагинов здесь тот же, что в разделе; генерации и галерея работают
// на заглушках адаптеров — настоящие адаптеры даёт приложение.
const container = document.querySelector<HTMLElement>('#image-editor');

if (container !== null) {
    createEditor(container, {
        plugins: [
            generationsPlugin({ adapter: stubGenerationsAdapter(), pollIntervalMs: 1500 }),
            textPlugin(),
            drawingPlugin(),
            imagePlugin({ adapter: stubGalleryAdapter() }),
            layersPlugin(),
            canvasSizePlugin(),
            exportPlugin(),
        ],
    });
}
