import { beforeEach, expect, test } from 'vitest';
import { createGalleryAdapter } from '../../resources/js/image-editor/gallery-adapter';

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

/** Адаптер галереи поверх подменённой сети. */
function adapterWith(body: unknown, status = 200) {
    return createGalleryAdapter({ csrfToken: 'токен', fetchJson: respondWith(body, status) });
}

/** Картинка в форме ответа контура. */
function image(id: number) {
    return {
        id,
        url: `https://storage.test/${id}.jpg`,
        previewUrl: `https://storage.test/${id}-preview.jpg`,
        width: 2600,
        height: 1950,
        fileName: `кадр-${id}.jpg`,
        createdAt: null,
    };
}

test('страница галереи разбирается вместе с курсором, счётчиком и пределом', async () => {
    const page = await adapterWith({
        images: [image(3)],
        nextCursor: 'курсор',
        usedCount: 7,
        limit: 100,
    }).listImages(null);

    expect(page.images).toHaveLength(1);
    expect(page.nextCursor).toBe('курсор');
    expect(page.usedCount).toBe(7);
    expect(page.limit).toBe(100);
    expect(sent[0]?.url).toBe('/app/image-editor/gallery-images');
});

test('курсор уходит в запрос следующей страницы', async () => {
    await adapterWith({ images: [], nextCursor: null, usedCount: 0, limit: 100 }).listImages(
        'курсор',
    );

    expect(sent[0]?.url).toBe(
        '/app/image-editor/gallery-images?cursor=%D0%BA%D1%83%D1%80%D1%81%D0%BE%D1%80',
    );
});

test('загрузка уходит формой с токеном CSRF и без навязанного типа содержимого', async () => {
    const file = new File([new Uint8Array(8)], 'кадр.jpg', { type: 'image/jpeg' });

    const result = await adapterWith({
        isUploaded: true,
        image: image(1),
        refusalMessage: null,
        usedCount: 1,
        limit: 100,
    }).uploadImage(file);

    const headers = sent[0]?.init?.headers as Record<string, string>;

    expect(result.isUploaded).toBe(true);
    expect(result.image?.id).toBe(1);
    expect(sent[0]?.init?.method).toBe('POST');
    expect(sent[0]?.init?.body).toBeInstanceOf(FormData);
    expect((sent[0]?.init?.body as FormData).get('file')).toBe(file);
    expect(headers['X-CSRF-TOKEN']).toBe('токен');
    expect(headers['Content-Type']).toBeUndefined();
});

test('отказ по пределу приходит ответом, а не ошибкой', async () => {
    const result = await adapterWith({
        isUploaded: false,
        image: null,
        refusalMessage: 'В галерее помещается 100 картинок. Удалите ненужные, чтобы загрузить новую.',
        usedCount: 100,
        limit: 100,
    }).uploadImage(new File([new Uint8Array(8)], 'кадр.jpg', { type: 'image/jpeg' }));

    expect(result.isUploaded).toBe(false);
    expect(result.refusalMessage).toContain('помещается 100 картинок');
});

test('удаление уходит своим методом с токеном CSRF и обходится без тела ответа', async () => {
    await adapterWith(null, 204).deleteImage(7);

    const headers = sent[0]?.init?.headers as Record<string, string>;

    expect(sent[0]?.url).toBe('/app/image-editor/gallery-images/7');
    expect(sent[0]?.init?.method).toBe('DELETE');
    expect(headers['X-CSRF-TOKEN']).toBe('токен');
});

test('неподходящий файл объясняется сообщением поля', async () => {
    await expect(
        adapterWith({ errors: { file: ['Картинка слишком большая: в ней больше 80 миллионов точек.'] } }, 422)
            .uploadImage(new File([new Uint8Array(8)], 'огромный.jpg', { type: 'image/jpeg' })),
    ).rejects.toThrow('80 миллионов точек');
});

test('тело сверх предела веб-сервера объясняется словами', async () => {
    await expect(
        adapterWith({}, 413).uploadImage(
            new File([new Uint8Array(8)], 'тяжёлый.jpg', { type: 'image/jpeg' }),
        ),
    ).rejects.toThrow('Файл слишком большой');
});

test('чужая картинка объясняется словами, а не кодом ответа', async () => {
    await expect(adapterWith({}, 404).deleteImage(7)).rejects.toThrow('Запись не найдена');
});

/** Подменённая сеть, которая до ответа не доходит. */
function failWith(error: unknown): typeof fetch {
    return (() => Promise.reject(error)) as unknown as typeof fetch;
}

test('обрыв сети объясняется словами, а не ошибкой браузера', async () => {
    await expect(
        createGalleryAdapter({
            csrfToken: 'токен',
            fetchJson: failWith(new TypeError('Failed to fetch')),
        }).listImages(null),
    ).rejects.toThrow('Сеть недоступна');
});

test('неразобранное тело ответа объясняется словами', async () => {
    const broken = (() =>
        Promise.resolve({
            ok: true,
            status: 200,
            json: () => Promise.reject(new SyntaxError('Unexpected token <')),
        } as unknown as Response)) as unknown as typeof fetch;

    await expect(
        createGalleryAdapter({ csrfToken: 'токен', fetchJson: broken }).listImages(null),
    ).rejects.toThrow('Ответ сервера не разобран');
});
