import { beforeEach, expect, test } from 'vitest';
import { createGenerationsAdapter } from '../../resources/js/image-editor/adapter';
import { readMountSettings } from '../../resources/js/image-editor/settings';

/** Запрос, который адаптер отправил. */
interface SentRequest {
    url: string;
    init: RequestInit | undefined;
}

let sent: SentRequest[] = [];

beforeEach(() => {
    sent = [];
});

/** Подменённая сеть: адаптер проверяется без сервера. */
function respondWith(body: unknown, status = 200): typeof fetch {
    return ((url: string, init?: RequestInit) => {
        sent.push({ url, init });

        return Promise.resolve({
            ok: status >= 200 && status < 300,
            status,
            json: () => Promise.resolve(body),
        } as Response);
    }) as unknown as typeof fetch;
}

/** Адаптер поверх подменённой сети. */
function adapterWith(body: unknown, status = 200) {
    return createGenerationsAdapter({ csrfToken: 'токен', fetchJson: respondWith(body, status) });
}

test('перечень моделей разбирается из обёртки ответа', async () => {
    const models = await adapterWith({
        models: [{ id: 1, name: 'Быстрая модель', parameters: [], maxImages: 4, estimatedPrice: 800 }],
    }).listModels();

    expect(models).toHaveLength(1);
    expect(models[0]?.name).toBe('Быстрая модель');
    expect(sent[0]?.url).toBe('/app/image-editor/image-models?mode=text_to_image');
});

test('страница генераций разбирается вместе с курсором следующей', async () => {
    const page = await adapterWith({
        generations: [{ id: 3, status: 'succeeded', images: [] }],
        nextCursor: 'курсор',
    }).listGenerations(null);

    expect(page.generations).toHaveLength(1);
    expect(page.nextCursor).toBe('курсор');
});

test('курсор уходит в запрос следующей страницы', async () => {
    await adapterWith({ generations: [], nextCursor: null }).listGenerations('курсор');

    expect(sent[0]?.url).toBe('/app/image-editor/image-generations?cursor=%D0%BA%D1%83%D1%80%D1%81%D0%BE%D1%80');
});

test('пустой курсор последней страницы читается как конец списка', async () => {
    const page = await adapterWith({ generations: [], nextCursor: '' }).listGenerations(null);

    expect(page.nextCursor).toBeNull();
});

test('изменяющий запрос несёт токен CSRF и тело в JSON', async () => {
    await adapterWith({ isStarted: true, generationId: 7 }).startGeneration({
        imageModelId: 1,
        prompt: 'Кот',
        imagesCount: 1,
        parameters: [{ name: 'image_size', value: 'square_hd' }],
    });

    const headers = sent[0]?.init?.headers as Record<string, string>;

    expect(sent[0]?.init?.method).toBe('POST');
    expect(headers['X-CSRF-TOKEN']).toBe('токен');
    expect(JSON.parse(String(sent[0]?.init?.body)).prompt).toBe('Кот');
});

test('отказ запуска приходит ответом, а не ошибкой', async () => {
    const result = await adapterWith({
        isStarted: false,
        generationId: null,
        refusalReason: 'insufficient_funds',
        refusalMessage: 'Не хватает 3,00 ₽ на балансе. Пополните баланс и повторите запуск.',
        shortfallAmount: 300,
        pendingCount: 0,
    }).startGeneration({ imageModelId: 1, prompt: 'Кот', imagesCount: 1, parameters: [] });

    expect(result.isStarted).toBe(false);
    expect(result.refusalMessage).toContain('3,00 ₽');
});

test('чужая запись объясняется словами, а не кодом ответа', async () => {
    await expect(adapterWith({}, 404).getGeneration(7)).rejects.toThrow('Запись не найдена');
});

test('неверный ввод объясняется первым сообщением о поле', async () => {
    await expect(
        adapterWith({ errors: { imagesCount: ['Эта модель отдаёт не больше 1 изображений за генерацию.'] } }, 422)
            .startGeneration({ imageModelId: 1, prompt: 'Кот', imagesCount: 2, parameters: [] }),
    ).rejects.toThrow('не больше 1 изображений');
});

test('закончившаяся сессия объясняется отдельно от прочих отказов', async () => {
    await expect(adapterWith({}, 419).listGenerations(null)).rejects.toThrow('Сессия закончилась');
});

test('прочий отказ называет код ответа', async () => {
    await expect(adapterWith({}, 500).listModels()).rejects.toThrow('сервер ответил 500');
});

test('настройки монтирования читаются с контейнера', () => {
    const container = document.createElement('div');

    container.dataset.settings = JSON.stringify({
        plugins: ['projects', 'generations', 'text', ''],
        sourceImage: { url: 'https://storage.test/result.png', width: 1024, height: 768 },
        newProjectName: 'Изображение от 21.09.2026',
    });

    const settings = readMountSettings(container);

    expect(settings.plugins).toEqual(['projects', 'generations', 'text']);
    expect(settings.sourceImage).toEqual({ url: 'https://storage.test/result.png', width: 1024, height: 768 });
    expect(settings.newProjectName).toBe('Изображение от 21.09.2026');
});

test('без имени нового проекта работу выбирают сами проекты', () => {
    const container = document.createElement('div');

    container.dataset.settings = JSON.stringify({ plugins: ['projects'] });

    expect(readMountSettings(container).newProjectName).toBeNull();
});

test('испорченные настройки монтирования открывают редактор пустым', () => {
    const container = document.createElement('div');

    container.dataset.settings = '{не json';

    expect(readMountSettings(container)).toEqual({
        plugins: [],
        sourceImage: null,
        newProjectName: null,
    });

    delete container.dataset.settings;

    expect(readMountSettings(container)).toEqual({
        plugins: [],
        sourceImage: null,
        newProjectName: null,
    });
});

test('исходное изображение без сторон приходит без них, а не с нулями', () => {
    const container = document.createElement('div');

    container.dataset.settings = JSON.stringify({
        plugins: [],
        sourceImage: { url: 'https://storage.test/result.png', width: null, height: 0 },
    });

    expect(readMountSettings(container).sourceImage).toEqual({
        url: 'https://storage.test/result.png',
        width: null,
        height: null,
    });
});
