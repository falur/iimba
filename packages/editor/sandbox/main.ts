import {
    canvasSizePlugin,
    createEditor,
    exportPlugin,
    generationsPlugin,
    imagePlugin,
    layersPlugin,
    textPlugin,
} from '../src/index.ts';
import { createDemoAdapter } from './demo-adapter.ts';

// Песочница запускает пакет в отрыве от приложения: ни его настроек, ни адресов здесь нет,
// а генерации отвечает демонстрационный адаптер.
const container = document.querySelector<HTMLElement>('#editor');

if (container === null) {
    throw new Error('Песочнице нужен контейнер #editor');
}

const settings = new URLSearchParams(window.location.search);

const editor = createEditor(container, {
    plugins: [
        canvasSizePlugin(),
        layersPlugin(),
        imagePlugin(),
        textPlugin(),
        generationsPlugin({
            adapter: createDemoAdapter({ isRefusing: settings.has('отказ') }),
            pollIntervalMs: Number(settings.get('опрос') ?? 300),
        }),
        exportPlugin(),
    ],
    draft: { key: 'iimba.editor.sandbox' },
});

// Управление редактором доступно из консоли браузера: песочница для того и нужна.
Object.defineProperty(window, 'editor', { value: editor });
