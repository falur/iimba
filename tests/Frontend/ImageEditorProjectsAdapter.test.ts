import { beforeEach, expect, test } from 'vitest';
import {
    KEEPALIVE_BODY_LIMIT_BYTES,
    createProjectsAdapter,
} from '../../resources/js/image-editor/projects-adapter';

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

/** Адаптер проектов поверх подменённой сети. */
function adapterWith(body: unknown, status = 200) {
    return createProjectsAdapter({ csrfToken: 'токен', fetchJson: respondWith(body, status) });
}

/** Отправленное тело запроса в разобранном виде. */
function sentBody(index = 0): Record<string, unknown> {
    return JSON.parse(String(sent[index]?.init?.body)) as Record<string, unknown>;
}

test('страница проектов разбирается вместе с курсором', async () => {
    const page = await adapterWith({
        projects: [{ id: 3, name: 'Афиша', updatedAt: '2026-09-21T09:00:00Z' }],
        nextCursor: 'курсор',
    }).listProjects(null);

    expect(page.projects).toHaveLength(1);
    expect(page.projects[0]?.id).toBe(3);
    expect(page.projects[0]?.name).toBe('Афиша');
    expect(page.projects[0]?.updatedAt).toBe('2026-09-21T09:00:00Z');
    expect(page.nextCursor).toBe('курсор');
    expect(sent[0]?.url).toBe('/app/image-editor/projects');
});

test('курсор уходит в запрос следующей страницы', async () => {
    await adapterWith({ projects: [], nextCursor: null }).listProjects('курсор');

    expect(sent[0]?.url).toBe(
        '/app/image-editor/projects?cursor=%D0%BA%D1%83%D1%80%D1%81%D0%BE%D1%80',
    );
});

test('заведение проекта уходит именем и документом с токеном CSRF', async () => {
    const created = await adapterWith({
        id: 7,
        name: 'Обложка',
        updatedAt: '2026-09-21T09:00:00Z',
    }).createProject('Обложка', '{"objects":[]}');

    expect(created.id).toBe(7);
    expect(sent[0]?.url).toBe('/app/image-editor/projects');
    expect(sent[0]?.init?.method).toBe('POST');
    expect(sentBody()).toEqual({ name: 'Обложка', document: '{"objects":[]}' });
    expect((sent[0]?.init?.headers as Record<string, string>)['X-CSRF-TOKEN']).toBe('токен');
});

test('чтение проекта приносит документ строкой как есть', async () => {
    const opened = await adapterWith({
        id: 5,
        name: 'Плакат',
        updatedAt: '2026-09-21T09:00:00Z',
        document: '{"version":1,"objects":[]}',
    }).readProject(5);

    expect(opened.document).toBe('{"version":1,"objects":[]}');
    expect(sent[0]?.url).toBe('/app/image-editor/projects/5');
});

test('сохранение документа уходит PUT и приносит новую дату изменения', async () => {
    const saved = await adapterWith({ updatedAt: '2026-09-21T10:15:00Z' }).saveDocument(
        5,
        '{"objects":[1]}',
        false,
    );

    expect(saved.updatedAt).toBe('2026-09-21T10:15:00Z');
    expect(sent[0]?.url).toBe('/app/image-editor/projects/5');
    expect(sent[0]?.init?.method).toBe('PUT');
    expect(sentBody()).toEqual({ document: '{"objects":[1]}' });
    expect(sent[0]?.init?.keepalive).toBe(false);
});

test('отправка при уходе со страницы переживает уничтожение страницы', async () => {
    await adapterWith({ updatedAt: '2026-09-21T10:15:00Z' }).saveDocument(
        5,
        '{"objects":[1]}',
        true,
    );

    expect(sent[0]?.init?.keepalive).toBe(true);
});

test('сцена сверх предела уходит обычным запросом: с ним браузер её примет', async () => {
    const heavy = JSON.stringify({ objects: ['a'.repeat(KEEPALIVE_BODY_LIMIT_BYTES)] });

    await adapterWith({ updatedAt: '2026-09-21T10:15:00Z' }).saveDocument(5, heavy, true);

    expect(sent[0]?.init?.keepalive).toBe(false);
});

test('переименование уходит PATCH и приносит новую строку списка', async () => {
    const renamed = await adapterWith({
        id: 5,
        name: 'Новое имя',
        updatedAt: '2026-09-21T10:20:00Z',
    }).renameProject(5, 'Новое имя');

    expect(renamed.name).toBe('Новое имя');
    expect(sent[0]?.init?.method).toBe('PATCH');
    expect(sentBody()).toEqual({ name: 'Новое имя' });
});

test('удаление уходит DELETE и переживает ответ без тела', async () => {
    await expect(adapterWith(null, 204).deleteProject(5)).resolves.toBeUndefined();

    expect(sent[0]?.url).toBe('/app/image-editor/projects/5');
    expect(sent[0]?.init?.method).toBe('DELETE');
});

test('отказ маршрута приходит причиной словами', async () => {
    await expect(
        adapterWith({ errors: { document: ['Сцена слишком велика.'] } }, 422).saveDocument(
            5,
            '{}',
            false,
        ),
    ).rejects.toThrow('Сцена слишком велика.');

    await expect(adapterWith(null, 404).readProject(9)).rejects.toThrow(
        'Запись не найдена: возможно, её удалили.',
    );
});
