import {
    canvasSizePlugin,
    createEditor,
    exportPlugin,
    generationsPlugin,
    imagePlugin,
    layersPlugin,
    textPlugin,
} from '../src/index';
import { stubGenerationsAdapter } from './stub-adapter';

// Песочница запускает редактор в отрыве от приложения: пакет проверяется
// собственными командами из собственного каталога, без Laravel и без раздела.
// Состав плагинов здесь тот же, что в разделе; генерации работают на заглушке
// адаптера — настоящий адаптер даёт приложение.
const container = document.querySelector<HTMLElement>('#image-editor');

if (container !== null) {
    createEditor(container, {
        plugins: [
            generationsPlugin({ adapter: stubGenerationsAdapter(), pollIntervalMs: 1500 }),
            textPlugin(),
            imagePlugin(),
            layersPlugin(),
            canvasSizePlugin(),
            exportPlugin(),
        ],
    });
}
