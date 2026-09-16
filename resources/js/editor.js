import {
    canvasSizePlugin,
    createEditor,
    createImageObject,
    exportPlugin,
    generationsPlugin,
    imagePlugin,
    layersPlugin,
    textPlugin,
} from '@iimba/editor';
import '@iimba/editor/styles.css';

import { createGenerationsAdapter } from './editor-adapter';

/**
 * Состав плагинов: страница называет их именами, а какие фабрики за ними стоят,
 * решает приложение. Пакет о разделе и его настройках ничего не знает.
 */
const pluginFactories = {
    canvas_size: canvasSizePlugin,
    layers: layersPlugin,
    image: imagePlugin,
    text: textPlugin,
    export: exportPlugin,
    generations: () => generationsPlugin({ adapter: createGenerationsAdapter() }),
};

/**
 * Собирает документ с исходным изображением генерации. Стороны приходят
 * со страницы; если их нет, берутся из самого загруженного файла.
 */
async function documentWithSource(sourceImage) {
    const size = await measure(sourceImage);
    const canvas = { width: size.width, height: size.height, background: '#ffffff' };

    return {
        canvas,
        objects: [
            createImageObject(
                { src: sourceImage.url, naturalWidth: size.width, naturalHeight: size.height },
                canvas,
                'Генерация',
            ),
        ],
    };
}

function measure(sourceImage) {
    if (sourceImage.width > 0 && sourceImage.height > 0) {
        return Promise.resolve({ width: sourceImage.width, height: sourceImage.height });
    }

    return new Promise((resolve) => {
        const image = new Image();

        image.crossOrigin = 'anonymous';
        image.addEventListener('load', () =>
            resolve({ width: image.naturalWidth, height: image.naturalHeight }),
        );
        image.addEventListener('error', () => resolve({ width: 1024, height: 1024 }));
        image.src = sourceImage.url;
    });
}

/**
 * Монтирует редактор в контейнер раздела по настройкам, которые отдала страница.
 */
export async function mountEditor(container) {
    const settings = JSON.parse(container.dataset.editor ?? '{}');
    const plugins = (settings.plugins ?? [])
        .map((name) => pluginFactories[name])
        .filter((factory) => factory !== undefined)
        .map((factory) => factory());

    const document_ = settings.sourceImage ? await documentWithSource(settings.sourceImage) : undefined;

    return createEditor(container, {
        plugins,
        ...(document_ === undefined ? {} : { document: document_ }),
    });
}

function mountAll() {
    for (const container of document.querySelectorAll('[data-editor]')) {
        if (container.dataset.editorMounted === undefined) {
            container.dataset.editorMounted = 'да';
            void mountEditor(container);
        }
    }
}

document.addEventListener('DOMContentLoaded', mountAll);
document.addEventListener('livewire:navigated', mountAll);

window.iimbaMountEditor = mountEditor;
