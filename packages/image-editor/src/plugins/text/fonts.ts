import type { TextObjectData } from './text-data';

export const DEFAULT_FONTS: readonly string[] = [
    'Roboto',
    'Open Sans',
    'Noto Sans',
    'Noto Serif',
    'Montserrat',
    'PT Sans',
    'PT Serif',
    'Source Sans 3',
    'Source Serif 4',
    'Lora',
    'Merriweather',
    'Oswald',
    'Raleway',
    'Ubuntu',
    'Rubik',
    'Comfortaa',
    'Playfair Display',
    'Exo 2',
    'Caveat',
    'Marck Script',
    'Bad Script',
    'Pacifico',
    'Lobster',
    'Amatic SC',
    'Neucha',
    'Kelly Slab',
    'Poiret One',
    'Comforter',
    'Rubik Glitch',
    'Rubik Mono One',
    'Press Start 2P',
    'Ruslan Display',
];

const loadedFonts = new Map<string, Promise<void>>();

/** Оба алфавита загружаются до повторного измерения текста и экспорта. */
export function loadTextFont(data: TextObjectData): Promise<void> {
    if (typeof document === 'undefined' || document.fonts === undefined) {
        return Promise.resolve();
    }

    const font = `${data.italic ? 'italic' : 'normal'} ${data.weight === 'bold' ? 700 : 400} 32px ${data.fontFamily.includes(',') ? data.fontFamily : JSON.stringify(data.fontFamily)}`;
    let promise = loadedFonts.get(font);

    if (promise === undefined) {
        promise = document.fonts
            .load(font, 'Привет Hello Ёё')
            .then(() => undefined)
            .catch(() => {
                loadedFonts.delete(font);
                throw new Error('Не удалось загрузить выбранный шрифт.');
            });
        loadedFonts.set(font, promise);
    }
    return promise;
}
