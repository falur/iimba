import { QueryClient } from '@tanstack/vue-query';
import Konva from 'konva';
import { createPinia, setActivePinia } from 'pinia';
import { beforeEach, expect, test } from 'vitest';
import { addObject } from '../src/core/commands';
import type { EditorDocument } from '../src/core/document';
import { createEmptyDocument, createSceneObject } from '../src/core/document';
import type { EditorContext, EditorStores } from '../src/core/plugins';
import { PluginRegistry } from '../src/core/plugins';
import type {
    EditorProject,
    ProjectDocument,
    ProjectPage,
    ProjectSaved,
    ProjectsAdapter,
    ProjectsSession,
} from '../src/plugins/projects';
import { createProjectsSession, projectsPlugin } from '../src/plugins/projects';
import { useDocumentStore } from '../src/stores/document-store';
import { useSelectionStore } from '../src/stores/selection-store';
import { useToolStore } from '../src/stores/tool-store';
import { useViewportStore } from '../src/stores/viewport-store';

/** Тип объекта сцены, которым проверяется перенос документа целиком. */
const PROBE_TYPE = 'проба';

beforeEach(() => {
    setActivePinia(createPinia());
});

/** Отсрочка отправки без часов: тест сам решает, когда выйдет её срок. */
function createTimer(): {
    defer: (callback: () => void, delayMs: number) => () => void;
    pending: () => number;
    fire: () => void;
} {
    let scheduled: (() => void) | null = null;

    return {
        defer: (callback) => {
            scheduled = callback;

            return () => {
                scheduled = null;
            };
        },
        pending: () => (scheduled === null ? 0 : 1),
        fire: () => {
            const callback = scheduled;

            scheduled = null;
            callback?.();
        },
    };
}

/** Заглушка проектов, помнящая всё, о чём её просили. */
interface StubAdapter extends ProjectsAdapter {
    readonly saves: { id: number; document: string; isLeavingPage: boolean }[];
    readonly creates: { name: string; document: string }[];
    readonly reads: number[];
    readonly deletes: number[];
}

function createAdapter(
    projects: EditorProject[],
    documents: Record<number, string> = {},
    hold?: () => Promise<void>,
): StubAdapter {
    const saves: { id: number; document: string; isLeavingPage: boolean }[] = [];
    const creates: { name: string; document: string }[] = [];
    const reads: number[] = [];
    const deletes: number[] = [];
    const stored = { ...documents };

    let list = [...projects];
    let nextId = 100;

    return {
        saves,
        creates,
        reads,
        deletes,
        listProjects: (): Promise<ProjectPage> =>
            Promise.resolve({ projects: [...list], nextCursor: null }),
        createProject: (name, document): Promise<EditorProject> => {
            creates.push({ name, document });

            const created: EditorProject = {
                id: nextId++,
                name,
                updatedAt: '2026-09-21T09:00:00Z',
            };

            stored[created.id] = document;
            list = [created, ...list];

            return Promise.resolve(created);
        },
        readProject: (id): Promise<ProjectDocument> => {
            reads.push(id);

            const project = list.find((candidate) => candidate.id === id);

            if (project === undefined) {
                return Promise.reject(new Error('Проект не найден.'));
            }

            return Promise.resolve({ ...project, document: stored[id] ?? '' });
        },
        saveDocument: async (id, document, isLeavingPage): Promise<ProjectSaved> => {
            saves.push({ id, document, isLeavingPage });
            stored[id] = document;

            if (hold !== undefined) {
                await hold();
            }

            return { updatedAt: '2026-09-21T09:30:00Z' };
        },
        renameProject: (id, name): Promise<EditorProject> => {
            list = list.map((project) => (project.id === id ? { ...project, name } : project));

            const renamed = list.find((project) => project.id === id);

            if (renamed === undefined) {
                return Promise.reject(new Error('Проект не найден.'));
            }

            return Promise.resolve(renamed);
        },
        deleteProject: (id): Promise<void> => {
            deletes.push(id);
            list = list.filter((project) => project.id !== id);

            return Promise.resolve();
        },
    };
}

/** Сторы, реестр и контекст одного редактора — так же, как их собирает `createEditor`. */
function createHarness(): {
    context: EditorContext;
    stores: EditorStores;
    registry: PluginRegistry;
    messages: string[];
} {
    const stores: EditorStores = {
        document: useDocumentStore(),
        selection: useSelectionStore(),
        viewport: useViewportStore(),
        tools: useToolStore(),
    };

    const messages: string[] = [];
    const registry = new PluginRegistry(stores, new QueryClient(), (message) => {
        messages.push(message);
    });

    let captured: EditorContext | null = null;

    registry.install({
        id: 'проба',
        setup(context: EditorContext) {
            captured = context;

            context.registerObjectType({
                type: PROBE_TYPE,
                parse: (data) => data ?? {},
                serialize: (data) => data,
                renderer: { create: () => new Konva.Rect(), update: () => undefined },
            });
        },
    });

    if (captured === null) {
        throw new Error('Контекст не получен.');
    }

    // Об изменениях документа ядро говорит событием — так же, как это делает
    // смонтированный редактор.
    stores.document.core.subscribe((document: EditorDocument) => {
        registry.events.emit('document:changed', document);
    });

    return { context: captured, stores, registry, messages };
}

/** Документ с заданным числом объектов. */
function documentWith(count: number): EditorDocument {
    let document = createEmptyDocument();

    for (let index = 0; index < count; index += 1) {
        document = addObject(
            document,
            createSceneObject({ id: `объект-${index}`, type: PROBE_TYPE, data: {} }),
        );
    }

    return document;
}

/** Сохранённый документ с заданным числом объектов. */
function storedDocument(context: EditorContext, count: number): string {
    return JSON.stringify(context.serializeDocument(documentWith(count)));
}

/** Сколько объектов в сохранённом документе. */
function objectsIn(document: string): number {
    const parsed: unknown = JSON.parse(document);

    return (parsed as { objects: unknown[] }).objects.length;
}

/** Завершённое действие пользователя: один объект на холсте прибавился. */
function drawOnce(stores: EditorStores, index: number): void {
    stores.document.apply((document) =>
        addObject(
            document,
            createSceneObject({ id: `штрих-${index}`, type: PROBE_TYPE, data: {} }),
        ),
    );
}

/** Дождаться, пока разойдутся уже начатые обещания. */
function settled(): Promise<void> {
    return new Promise((resolve) => {
        setTimeout(resolve, 0);
    });
}

const PROJECT_TWO: EditorProject = { id: 2, name: 'Афиша', updatedAt: '2026-09-20T12:00:00Z' };
const PROJECT_ONE: EditorProject = { id: 1, name: 'Обложка', updatedAt: '2026-09-19T09:00:00Z' };

test('вход открывает самый свежий проект, а серия действий уходит одной отправкой', async () => {
    const { context, stores } = createHarness();
    const timer = createTimer();
    const adapter = createAdapter([PROJECT_TWO, PROJECT_ONE], {
        2: storedDocument(context, 0),
        1: storedDocument(context, 5),
    });

    const session = createProjectsSession({ context, adapter, defer: timer.defer });

    await session.start();

    expect(session.state.isCreateOpen.value).toBe(false);
    expect(session.state.isLoading.value).toBe(false);
    expect(adapter.reads).toEqual([2]);
    expect(session.state.current.value?.id).toBe(2);

    drawOnce(stores, 1);
    drawOnce(stores, 2);
    drawOnce(stores, 3);

    expect(timer.pending()).toBe(1);
    expect(session.state.saveState.value).toBe('pending');

    timer.fire();
    await settled();

    expect(adapter.saves).toHaveLength(1);
    expect(adapter.saves[0]?.id).toBe(2);
    expect(objectsIn(adapter.saves[0]?.document ?? '')).toBe(3);
    expect(session.state.saveState.value).toBe('saved');

    session.dispose();
});

test('документ, не менявшийся с прошлой отправки, не отправляется', async () => {
    const { context } = createHarness();
    const timer = createTimer();
    const adapter = createAdapter([PROJECT_TWO], { 2: storedDocument(context, 0) });

    const session = createProjectsSession({ context, adapter, defer: timer.defer });

    await session.start();

    expect(timer.pending()).toBe(0);

    await session.flush();

    expect(adapter.saves).toHaveLength(0);

    session.dispose();
});

test('открытие другого проекта досохраняет текущий и заменяет документ', async () => {
    const { context, stores } = createHarness();
    const timer = createTimer();
    const adapter = createAdapter([PROJECT_TWO, PROJECT_ONE], {
        2: storedDocument(context, 0),
        1: storedDocument(context, 4),
    });

    const session = createProjectsSession({ context, adapter, defer: timer.defer });

    await session.start();

    drawOnce(stores, 1);

    expect(timer.pending()).toBe(1);

    await session.open(PROJECT_ONE);

    expect(adapter.saves).toHaveLength(1);
    expect(adapter.saves[0]?.id).toBe(2);
    expect(timer.pending()).toBe(0);

    expect(session.state.current.value?.id).toBe(1);
    expect(stores.document.document.objects).toHaveLength(4);
    // История отмены начинается заново: отменять замену документа некуда.
    expect(stores.document.canUndo).toBe(false);

    session.dispose();
});

test('создание нового проекта досохраняет текущий и начинает с пустого холста', async () => {
    const { context, stores } = createHarness();
    const timer = createTimer();
    const adapter = createAdapter([PROJECT_TWO], { 2: storedDocument(context, 0) });

    const session = createProjectsSession({ context, adapter, defer: timer.defer });

    await session.start();

    drawOnce(stores, 1);

    await session.create('Афиша концерта');

    expect(adapter.saves).toHaveLength(1);
    expect(adapter.saves[0]?.id).toBe(2);

    expect(adapter.creates).toHaveLength(1);
    expect(adapter.creates[0]?.name).toBe('Афиша концерта');
    expect(objectsIn(adapter.creates[0]?.document ?? '')).toBe(0);

    expect(stores.document.document.objects).toHaveLength(0);
    expect(session.state.current.value?.name).toBe('Афиша концерта');

    session.dispose();
});

test('первое изменение пустого холста заводит проект «Без названия»', async () => {
    const { context, stores } = createHarness();
    const timer = createTimer();
    const adapter = createAdapter([]);

    const session = createProjectsSession({ context, adapter, defer: timer.defer });

    await session.start();

    expect(session.state.current.value).toBeNull();

    drawOnce(stores, 1);
    await settled();

    expect(adapter.creates).toHaveLength(1);
    expect(adapter.creates[0]?.name).toBe('Без названия');
    expect(objectsIn(adapter.creates[0]?.document ?? '')).toBe(1);
    expect(session.state.current.value?.name).toBe('Без названия');

    session.dispose();
});

test('редактор, смонтированный с документом и именем нового проекта, заводит его сразу', async () => {
    const { context, stores } = createHarness();
    const timer = createTimer();
    const adapter = createAdapter([PROJECT_TWO], { 2: storedDocument(context, 0) });

    // Исходное изображение кладёт на холст сам редактор при монтировании —
    // до того, как проекты начинают слушать изменения.
    stores.document.setDocument(documentWith(1));

    const session = createProjectsSession({
        context,
        adapter,
        newProjectName: 'Изображение от 21.09.2026',
        defer: timer.defer,
    });

    await session.start();

    expect(adapter.reads).toEqual([]);
    expect(adapter.creates).toHaveLength(1);
    expect(adapter.creates[0]?.name).toBe('Изображение от 21.09.2026');
    expect(objectsIn(adapter.creates[0]?.document ?? '')).toBe(1);
    expect(session.state.current.value?.name).toBe('Изображение от 21.09.2026');
    expect(stores.document.document.objects).toHaveLength(1);

    session.dispose();
});

test('изменение во время отправки уходит следующей отправкой, а не вместе с ней', async () => {
    const { context, stores } = createHarness();
    const timer = createTimer();

    // Отправка виснет, пока тест её не отпустит: так видно, что вторая
    // не уходит одновременно с первой.
    let release: () => void = () => undefined;
    const held = new Promise<void>((resolve) => {
        release = resolve;
    });

    const adapter = createAdapter([PROJECT_TWO], { 2: storedDocument(context, 0) }, () => held);

    const session = createProjectsSession({ context, adapter, defer: timer.defer });

    await session.start();

    drawOnce(stores, 1);
    timer.fire();
    await settled();

    expect(adapter.saves).toHaveLength(1);
    expect(session.state.saveState.value).toBe('saving');

    // Пока отправка висит, работа продолжается: второй отправки сейчас нет.
    drawOnce(stores, 2);
    timer.fire();
    await settled();

    expect(adapter.saves).toHaveLength(1);

    release();
    await settled();

    expect(adapter.saves).toHaveLength(2);
    expect(objectsIn(adapter.saves[1]?.document ?? '')).toBe(2);
    expect(session.state.saveState.value).toBe('saved');

    session.dispose();
});

test('удаление текущего проекта открывает следующий по свежести', async () => {
    const { context, stores } = createHarness();
    const timer = createTimer();
    const adapter = createAdapter([PROJECT_TWO, PROJECT_ONE], {
        2: storedDocument(context, 0),
        1: storedDocument(context, 3),
    });

    const session = createProjectsSession({ context, adapter, defer: timer.defer });

    await session.start();
    await session.remove(PROJECT_TWO);

    expect(adapter.deletes).toEqual([2]);
    expect(session.state.current.value?.id).toBe(1);
    expect(stores.document.document.objects).toHaveLength(3);

    session.dispose();
});

test('удаление последнего проекта оставляет пустой холст без текущего проекта', async () => {
    const { context, stores } = createHarness();
    const timer = createTimer();
    const adapter = createAdapter([PROJECT_TWO], { 2: storedDocument(context, 1) });

    const session = createProjectsSession({ context, adapter, defer: timer.defer });

    await session.start();
    await session.remove(PROJECT_TWO);

    expect(session.state.current.value).toBeNull();
    expect(stores.document.document.objects).toHaveLength(0);

    session.dispose();
});

/** Удаление, которое висит, пока тест его не отпустит: холст всё это время рабочий. */
function withHeldDelete(adapter: StubAdapter): {
    adapter: ProjectsAdapter;
    releaseDelete: () => void;
} {
    let releaseDelete: () => void = () => undefined;
    const heldDelete = new Promise<void>((resolve) => {
        releaseDelete = resolve;
    });

    return {
        adapter: {
            ...adapter,
            deleteProject: async (id) => {
                await heldDelete;

                return adapter.deleteProject(id);
            },
        },
        releaseDelete: () => releaseDelete(),
    };
}

test('штрих во время удаления последнего проекта не заводит проектов', async () => {
    const { context, stores } = createHarness();
    const timer = createTimer();
    const adapter = createAdapter([PROJECT_TWO], { 2: storedDocument(context, 4) });
    const held = withHeldDelete(adapter);

    const session = createProjectsSession({ context, adapter: held.adapter, defer: timer.defer });

    await session.start();

    const removing = session.remove(PROJECT_TWO);

    await settled();

    // Человек не отрывается от холста и дорисовывает штрих в удаляемую работу.
    drawOnce(stores, 1);

    held.releaseDelete();
    await removing;
    await settled();

    // Штрих удалили вместе с работой: своего проекта он не заводит, и на месте
    // обещанного пустого холста не встаёт «Без названия».
    expect(adapter.creates).toHaveLength(0);
    expect(session.state.current.value).toBeNull();
    expect(stores.document.document.objects).toHaveLength(0);

    session.dispose();
});

test('штрих во время удаления текущего проекта не возвращает удалённую работу в список', async () => {
    const { context, stores } = createHarness();
    const timer = createTimer();
    const adapter = createAdapter([PROJECT_TWO, PROJECT_ONE], {
        2: storedDocument(context, 4),
        1: storedDocument(context, 3),
    });
    const held = withHeldDelete(adapter);

    const session = createProjectsSession({ context, adapter: held.adapter, defer: timer.defer });

    await session.start();

    const removing = session.remove(PROJECT_TWO);

    await settled();

    drawOnce(stores, 1);

    held.releaseDelete();
    await removing;
    await settled();

    // Копия удалённой работы вместе со штрихом не встаёт в список под другим
    // именем: на холсте открыт следующий по свежести проект.
    expect(adapter.creates).toHaveLength(0);
    expect(session.state.current.value?.id).toBe(1);
    expect(stores.document.document.objects).toHaveLength(3);

    session.dispose();
});

test('переименование меняет имя текущего проекта', async () => {
    const { context } = createHarness();
    const timer = createTimer();
    const adapter = createAdapter([PROJECT_TWO], { 2: storedDocument(context, 0) });

    const session = createProjectsSession({ context, adapter, defer: timer.defer });

    await session.start();
    await session.rename(PROJECT_TWO, 'Новое имя');

    expect(session.state.current.value?.name).toBe('Новое имя');

    session.dispose();
});

test('неудачная отправка оставляет «Не сохранено», объясняет причину и не трогает работу', async () => {
    const { context, stores, messages } = createHarness();
    const timer = createTimer();
    const adapter = createAdapter([PROJECT_TWO], { 2: storedDocument(context, 0) });
    const failing: ProjectsAdapter = {
        ...adapter,
        saveDocument: () => Promise.reject(new Error('Сеть недоступна.')),
    };

    const session = createProjectsSession({ context, adapter: failing, defer: timer.defer });

    await session.start();

    drawOnce(stores, 1);
    timer.fire();
    await settled();

    expect(session.state.saveState.value).toBe('unsaved');
    expect(stores.document.document.objects).toHaveLength(1);
    expect(messages).toEqual(['Сеть недоступна.']);

    session.dispose();
});

test('признак отказа поднимает сорвавшаяся отправка, а не само действие', async () => {
    const { context, stores, messages } = createHarness();
    const timer = createTimer();
    const adapter = createAdapter([PROJECT_TWO], { 2: storedDocument(context, 0) });
    const failing: ProjectsAdapter = {
        ...adapter,
        saveDocument: () => Promise.reject(new Error('Сеть недоступна.')),
    };

    const session = createProjectsSession({ context, adapter: failing, defer: timer.defer });

    await session.start();

    drawOnce(stores, 1);

    // Действие завершено, срок отправки ещё не вышел: сорваться было нечему.
    expect(session.state.saveState.value).toBe('pending');
    expect(messages).toEqual([]);

    timer.fire();
    await settled();

    expect(session.state.saveState.value).toBe('unsaved');

    // Следующее действие отказ не гасит: работа сохранённой не стала.
    drawOnce(stores, 2);

    expect(session.state.saveState.value).toBe('unsaved');

    session.dispose();
});

test('две неудачные отправки подряд не повторяют одно и то же сообщение', async () => {
    const { context, stores, messages } = createHarness();
    const timer = createTimer();
    const adapter = createAdapter([PROJECT_TWO], { 2: storedDocument(context, 0) });
    const failing: ProjectsAdapter = {
        ...adapter,
        saveDocument: () => Promise.reject(new Error('Сеть недоступна.')),
    };

    const session = createProjectsSession({ context, adapter: failing, defer: timer.defer });

    await session.start();

    drawOnce(stores, 1);
    timer.fire();
    await settled();

    drawOnce(stores, 2);
    timer.fire();
    await settled();

    expect(session.state.saveState.value).toBe('unsaved');
    expect(messages).toEqual(['Сеть недоступна.']);

    session.dispose();
});

test('уход со страницы отправляет документ не дожидаясь срока и признаком ухода', async () => {
    const { context, stores, registry } = createHarness();
    const timer = createTimer();
    const adapter = createAdapter([PROJECT_TWO], { 2: storedDocument(context, 0) });

    registry.install(projectsPlugin({ adapter, defer: timer.defer }));
    expect(registry.overlays).toHaveLength(1);

    await settled();

    drawOnce(stores, 1);

    expect(timer.pending()).toBe(1);
    expect(adapter.saves).toHaveLength(0);

    globalThis.window.dispatchEvent(new Event('pagehide'));
    await settled();

    expect(adapter.saves).toHaveLength(1);
    expect(objectsIn(adapter.saves[0]?.document ?? '')).toBe(1);
    // Обычный запрос браузер обрывает вместе с уничтожением страницы, поэтому
    // хранилищу нужно знать, что отправка идёт из закрываемой вкладки.
    expect(adapter.saves[0]?.isLeavingPage).toBe(true);

    registry.destroy();
    expect(registry.overlays).toHaveLength(0);
});

test('отправка по сроку идёт без признака ухода со страницы', async () => {
    const { context, stores } = createHarness();
    const timer = createTimer();
    const adapter = createAdapter([PROJECT_TWO], { 2: storedDocument(context, 0) });

    const session = createProjectsSession({ context, adapter, defer: timer.defer });

    await session.start();

    drawOnce(stores, 1);
    timer.fire();
    await settled();

    expect(adapter.saves[0]?.isLeavingPage).toBe(false);

    session.dispose();
});

test('изменение во время открытия другого проекта не теряется', async () => {
    const { context, stores } = createHarness();
    const timer = createTimer();
    const adapter = createAdapter([PROJECT_TWO, PROJECT_ONE], {
        2: storedDocument(context, 0),
        1: storedDocument(context, 4),
    });

    // Документ выбранного проекта идёт медленно: всё это время холст рабочий.
    let releaseRead: () => void = () => undefined;
    const heldRead = new Promise<void>((resolve) => {
        releaseRead = resolve;
    });

    const slow: ProjectsAdapter = {
        ...adapter,
        readProject: async (id) => {
            if (id === PROJECT_ONE.id) {
                await heldRead;
            }

            return adapter.readProject(id);
        },
    };

    const session = createProjectsSession({ context, adapter: slow, defer: timer.defer });

    await session.start();

    expect(session.state.current.value?.id).toBe(2);

    const opening = session.open(PROJECT_ONE);

    await settled();

    drawOnce(stores, 1);

    releaseRead();
    await opening;

    // Штрих принадлежит проекту 2: он ушёл туда, а не пропал вместе с заменой.
    expect(adapter.saves).toHaveLength(1);
    expect(adapter.saves[0]?.id).toBe(2);
    expect(objectsIn(adapter.saves[0]?.document ?? '')).toBe(1);

    expect(session.state.current.value?.id).toBe(1);
    expect(stores.document.document.objects).toHaveLength(4);

    session.dispose();
});

test('изменение до открытия первой работы уходит в свой проект, а не пропадает', async () => {
    const { context, stores, messages } = createHarness();
    const timer = createTimer();
    const adapter = createAdapter([PROJECT_TWO], { 2: storedDocument(context, 3) });

    // Документ самой свежей работы идёт медленно: холст всё это время рабочий,
    // выглядит пустым, и человек начинает рисовать, не дождавшись его.
    let releaseRead: () => void = () => undefined;
    const heldRead = new Promise<void>((resolve) => {
        releaseRead = resolve;
    });

    const slow: ProjectsAdapter = {
        ...adapter,
        readProject: async (id) => {
            await heldRead;

            return adapter.readProject(id);
        },
    };

    const session = createProjectsSession({ context, adapter: slow, defer: timer.defer });

    const starting = session.start();

    await settled();

    drawOnce(stores, 1);

    releaseRead();
    await starting;

    // Текущего проекта у штриха ещё не было, поэтому он завёл свой, а не исчез
    // вместе с пришедшим документом.
    expect(adapter.creates).toHaveLength(1);
    expect(adapter.creates[0]?.name).toBe('Без названия');
    expect(objectsIn(adapter.creates[0]?.document ?? '')).toBe(1);

    expect(session.state.current.value?.id).toBe(2);
    expect(stores.document.document.objects).toHaveLength(3);
    expect(session.state.saveState.value).toBe('saved');
    expect(messages).toEqual([]);

    session.dispose();
});

test('неудачная загрузка списка на входе не заводит новый проект вместо существующего', async () => {
    const { context, stores, messages } = createHarness();
    const timer = createTimer();
    const adapter = createAdapter([PROJECT_TWO], { 2: storedDocument(context, 3) });

    let hasFailed = false;
    const flaky: ProjectsAdapter = {
        ...adapter,
        listProjects: (cursor) => {
            if (!hasFailed) {
                hasFailed = true;

                return Promise.reject(new Error('Проекты не загрузились.'));
            }

            return adapter.listProjects(cursor);
        },
    };

    const session = createProjectsSession({ context, adapter: flaky, defer: timer.defer });

    await session.start();

    expect(session.state.current.value).toBeNull();
    expect(messages).toEqual(['Проекты не загрузились.']);

    drawOnce(stores, 1);
    await settled();

    // Первое изменение перечитывает список и открывает существующую работу,
    // а не заводит «Без названия» вместо неё. Сам штрих при этом не пропадает:
    // текущего проекта у него не было, и он ушёл в свой.
    expect(adapter.creates).toHaveLength(1);
    expect(objectsIn(adapter.creates[0]?.document ?? '')).toBe(1);
    expect(session.state.current.value?.id).toBe(2);
    expect(stores.document.document.objects).toHaveLength(3);

    session.dispose();
});

test('череда действий при неработающем списке не множит сообщения', async () => {
    const { context, stores, messages } = createHarness();
    const timer = createTimer();
    const adapter = createAdapter([]);

    let listCalls = 0;
    const broken: ProjectsAdapter = {
        ...adapter,
        listProjects: (): Promise<ProjectPage> => {
            listCalls += 1;

            return Promise.reject(new Error('Проекты не загрузились.'));
        },
    };

    const session = createProjectsSession({ context, adapter: broken, defer: timer.defer });

    await session.start();

    for (let index = 1; index <= 5; index += 1) {
        drawOnce(stores, index);

        await settled();
    }

    // Каждое действие даёт списку новую попытку, но о череде отказов сказано
    // один раз: стопка одинаковых карточек закрыла бы холст.
    expect(listCalls).toBe(6);
    expect(messages).toEqual(['Проекты не загрузились.']);
    expect(adapter.creates).toHaveLength(0);

    session.dispose();
});

test('вкладка проектов встаёт в ленте первой', () => {
    const { registry } = createHarness();
    const adapter = createAdapter([]);

    registry.install(projectsPlugin({ adapter }));

    const tab = registry.panelTabs.find((candidate) => candidate.id === 'projects');

    expect(tab?.title).toBe('Проекты');
    expect(tab?.order).toBe(1);

    registry.destroy();
});

test('выбор проекта во время входа не отменяется пришедшей позже работой', async () => {
    const { context, stores } = createHarness();
    const timer = createTimer();
    const adapter = createAdapter([PROJECT_TWO, PROJECT_ONE], {
        2: storedDocument(context, 7),
        1: storedDocument(context, 3),
    });

    // Документ самой свежей работы идёт медленно, список приходит сразу:
    // вкладка «Проекты» открыта и работает, пока вход ещё дочитывает документ.
    let releaseRead: () => void = () => undefined;
    const heldRead = new Promise<void>((resolve) => {
        releaseRead = resolve;
    });

    const slow: ProjectsAdapter = {
        ...adapter,
        readProject: async (id) => {
            if (id === PROJECT_TWO.id) {
                await heldRead;
            }

            return adapter.readProject(id);
        },
    };

    const session = createProjectsSession({ context, adapter: slow, defer: timer.defer });

    const starting = session.start();

    await settled();

    // Человек выбирает работу сам, не дождавшись входа.
    await session.open(PROJECT_ONE);

    expect(session.state.current.value?.id).toBe(1);

    releaseRead();
    await starting;

    // Выбор пользователя сделан позже, поэтому пришедшая работа входа его
    // не вытесняет: ни в строке текущего проекта, ни на холсте.
    expect(session.state.current.value?.id).toBe(1);
    expect(stores.document.document.objects).toHaveLength(3);

    session.dispose();
});

test('новый проект во время входа не бросается', async () => {
    const { context, stores } = createHarness();
    const timer = createTimer();
    const adapter = createAdapter([PROJECT_TWO], { 2: storedDocument(context, 7) });

    let releaseRead: () => void = () => undefined;
    const heldRead = new Promise<void>((resolve) => {
        releaseRead = resolve;
    });

    const slow: ProjectsAdapter = {
        ...adapter,
        readProject: async (id) => {
            await heldRead;

            return adapter.readProject(id);
        },
    };

    const session = createProjectsSession({ context, adapter: slow, defer: timer.defer });

    const starting = session.start();

    await settled();

    await session.create('Моя новая работа');

    expect(session.state.current.value?.name).toBe('Моя новая работа');

    releaseRead();
    await starting;

    // Заведённый проект остаётся текущим, и холст у него пустой: иначе человек
    // рисовал бы в старой работе, считая, что начал новую.
    expect(session.state.current.value?.name).toBe('Моя новая работа');
    expect(stores.document.document.objects).toHaveLength(0);

    session.dispose();
});

/**
 * Вход, на котором человек начал рисовать, не дождавшись работы: штриху заводят
 * «Без названия», и заведение виснет, пока тест его не отпустит. Вкладка
 * «Проекты» всё это время живая — нажатия блокирует только сама панель на своих
 * действиях, а о заведении, начатом штрихом, она не знает.
 */
async function startWithHeldAdoption(): Promise<{
    session: ProjectsSession;
    adapter: StubAdapter;
    stores: EditorStores;
    starting: Promise<void>;
    adoptions: (() => void)[];
}> {
    const { context, stores } = createHarness();
    const timer = createTimer();
    const adapter = createAdapter([PROJECT_TWO, PROJECT_ONE], {
        2: storedDocument(context, 7),
        1: storedDocument(context, 3),
    });

    let releaseRead: () => void = () => undefined;
    const heldRead = new Promise<void>((resolve) => {
        releaseRead = resolve;
    });

    // Каждое заведение виснет своим обещанием: так тест решает не только когда,
    // но и в каком порядке они доходят с сервера.
    const adoptions: (() => void)[] = [];

    const slow: ProjectsAdapter = {
        ...adapter,
        readProject: async (id) => {
            if (id === PROJECT_TWO.id) {
                await heldRead;
            }

            return adapter.readProject(id);
        },
        createProject: async (name, document) => {
            await new Promise<void>((resolve) => {
                adoptions.push(resolve);
            });

            return adapter.createProject(name, document);
        },
    };

    const session = createProjectsSession({ context, adapter: slow, defer: timer.defer });
    const starting = session.start();

    await settled();

    // Холст выглядит пустым, документ самой свежей работы ещё идёт: человек рисует.
    drawOnce(stores, 1);

    releaseRead();
    await settled();

    return { session, adapter, stores, starting, adoptions };
}

/** Отпустить заведения так, чтобы начатое первым дошло последним. */
async function releaseAdoptionsBackwards(adoptions: (() => void)[]): Promise<void> {
    for (const release of [...adoptions].reverse()) {
        release();

        await settled();
    }
}

test('выбор работы во время заведения «Без названия» не отменяется им', async () => {
    const { session, stores, starting, adoptions } = await startWithHeldAdoption();

    // Заведение ещё идёт, а человек уже выбрал в списке сохранённую работу.
    const opening = session.open(PROJECT_ONE);

    await settled();

    await releaseAdoptionsBackwards(adoptions);
    await starting;
    await opening;

    // Выбор сделан позже заведения, поэтому «Без названия» не встаёт ни в строку
    // текущего проекта, ни на холст поверх открытой работы.
    expect(session.state.current.value?.id).toBe(1);
    expect(stores.document.document.objects).toHaveLength(3);

    session.dispose();
});

test('штрих заводит ровно один проект, даже если в это время открыли работу', async () => {
    const { session, adapter, starting, adoptions } = await startWithHeldAdoption();

    const opening = session.open(PROJECT_ONE);

    await settled();

    await releaseAdoptionsBackwards(adoptions);
    await starting;
    await opening;

    // Штрих ушёл в один проект, а не в два одинаковых пустых «Без названия».
    expect(adapter.creates).toHaveLength(1);
    expect(adapter.creates[0]?.name).toBe('Без названия');
    expect(objectsIn(adapter.creates[0]?.document ?? '')).toBe(1);

    session.dispose();
});

test('удаление, начатое раньше выбора работы, не сбрасывает текущий проект', async () => {
    const { context, stores } = createHarness();
    const timer = createTimer();
    const adapter = createAdapter([PROJECT_TWO, PROJECT_ONE], {
        2: storedDocument(context, 7),
        1: storedDocument(context, 3),
    });

    // Удаление идёт медленно: холст и список всё это время живые.
    let releaseDelete: () => void = () => undefined;
    const heldDelete = new Promise<void>((resolve) => {
        releaseDelete = resolve;
    });

    const slow: ProjectsAdapter = {
        ...adapter,
        deleteProject: async (id) => {
            await heldDelete;

            return adapter.deleteProject(id);
        },
    };

    const session = createProjectsSession({ context, adapter: slow, defer: timer.defer });

    await session.start();

    const removing = session.remove(PROJECT_TWO);

    await settled();

    // Пока удаление идёт, человек открывает другую работу.
    await session.open(PROJECT_ONE);

    releaseDelete();
    await removing;

    // Удаление началось раньше выбора, поэтому текущим остаётся открытая работа,
    // а не пустое место.
    expect(adapter.deletes).toEqual([2]);
    expect(session.state.current.value?.id).toBe(1);
    expect(stores.document.document.objects).toHaveLength(3);

    session.dispose();
});

test('пустой холст удаления не встаёт поверх работы, открытой позже', async () => {
    const { context, stores, messages } = createHarness();
    const timer = createTimer();
    const adapter = createAdapter([PROJECT_TWO, PROJECT_ONE], {
        2: storedDocument(context, 7),
        1: storedDocument(context, 3),
    });

    // Список после удаления не приходит: следующей работы у удаления нет,
    // и дальше оно ставит пустой холст.
    let releaseListing: () => void = () => undefined;
    const heldListing = new Promise<void>((resolve) => {
        releaseListing = resolve;
    });

    let hasListed = false;

    const slow: ProjectsAdapter = {
        ...adapter,
        listProjects: async (cursor) => {
            if (!hasListed) {
                hasListed = true;

                return adapter.listProjects(cursor);
            }

            await heldListing;

            throw new Error('Проекты не загрузились.');
        },
    };

    const session = createProjectsSession({ context, adapter: slow, defer: timer.defer });

    await session.start();

    const removing = session.remove(PROJECT_TWO);

    await settled();

    // Список после удаления ещё идёт, а человек уже открыл другую работу.
    await session.open(PROJECT_ONE);

    releaseListing();
    await removing;

    // Выбор сделан позже удаления, поэтому пустой холст его не стирает.
    expect(session.state.current.value?.id).toBe(1);
    expect(stores.document.document.objects).toHaveLength(3);
    expect(messages).toEqual(['Проекты не загрузились.']);

    session.dispose();
});

/**
 * Вход, который дочитывает документ самой свежей работы. Список уже пришёл,
 * вкладка «Проекты» живая: нажатия блокирует только сама панель на своих
 * действиях, а о загрузке, начатой входом, она не знает.
 */
function startWithHeldRead(context: EditorContext): {
    session: ProjectsSession;
    adapter: StubAdapter;
    starting: Promise<void>;
    releaseRead: () => void;
} {
    const timer = createTimer();
    const adapter = createAdapter([PROJECT_TWO, PROJECT_ONE], {
        2: storedDocument(context, 7),
        1: storedDocument(context, 3),
    });

    let releaseRead: () => void = () => undefined;
    const heldRead = new Promise<void>((resolve) => {
        releaseRead = resolve;
    });

    const slow: ProjectsAdapter = {
        ...adapter,
        readProject: async (id) => {
            if (id === PROJECT_TWO.id) {
                await heldRead;
            }

            return adapter.readProject(id);
        },
    };

    const session = createProjectsSession({ context, adapter: slow, defer: timer.defer });

    return { session, adapter, starting: session.start(), releaseRead: () => releaseRead() };
}

test('переименование во время входа не отменяет открытие последней работы', async () => {
    const { context, stores } = createHarness();
    const { session, starting, releaseRead } = startWithHeldRead(context);

    await settled();

    // Человек переименовал работу из списка, пока вход дочитывает документ.
    await session.rename(PROJECT_ONE, 'Новое имя');

    releaseRead();
    await starting;

    // Переименование холстом не распоряжается, поэтому вход доводит своё дело:
    // последняя работа открыта и стала текущей.
    expect(session.state.current.value?.id).toBe(2);
    expect(stores.document.document.objects).toHaveLength(7);

    session.dispose();
});

test('удаление не текущего проекта во время входа не отменяет открытие', async () => {
    const { context, stores } = createHarness();
    const { session, adapter, starting, releaseRead } = startWithHeldRead(context);

    await settled();

    // Текущего проекта на входе ещё нет, поэтому удаляемая работа холста
    // не касается: сбрасывать после неё нечего.
    await session.remove(PROJECT_ONE);

    releaseRead();
    await starting;

    expect(adapter.deletes).toEqual([1]);
    expect(session.state.current.value?.id).toBe(2);
    expect(stores.document.document.objects).toHaveLength(7);

    session.dispose();
});

test('пустой список сразу предлагает имя проекта, не создавая его до подтверждения', async () => {
    const { context } = createHarness();
    const adapter = createAdapter([]);
    const session = createProjectsSession({ context, adapter });
    await session.start();
    expect(session.state.isCreateOpen.value).toBe(true);
    expect(session.state.isLoading.value).toBe(false);
    expect(adapter.creates).toHaveLength(0);
    session.dispose();
});

test('индикатор виден до завершения чтения и снимается после ошибки открытия', async () => {
    const { context } = createHarness();
    const adapter = createAdapter([]);
    let rejectRead: (error: Error) => void = () => undefined;
    adapter.readProject = () =>
        new Promise((_resolve, reject) => {
            rejectRead = reject;
        });
    const session = createProjectsSession({ context, adapter });
    const opening = session.open(PROJECT_ONE);
    expect(session.state.isLoading.value).toBe(true);
    await settled();
    rejectRead(new Error('Нет сети'));
    await opening;
    expect(session.state.isLoading.value).toBe(false);
    expect(session.state.current.value).toBeNull();
    session.dispose();
});

test('закрытие редактора отправляет последние изменения до отмены таймера', async () => {
    const { context, stores, registry } = createHarness();
    const timer = createTimer();
    const adapter = createAdapter([PROJECT_TWO], { 2: storedDocument(context, 1) });
    registry.install(projectsPlugin({ adapter, defer: timer.defer }));
    await settled();

    drawOnce(stores, 1);
    expect(timer.pending()).toBe(1);
    registry.events.emit('editor:destroyed', undefined);
    registry.destroy();
    await settled();

    expect(adapter.saves).toHaveLength(1);
    expect(adapter.saves[0]?.isLeavingPage).toBe(true);
    expect(objectsIn(adapter.saves[0]?.document ?? '')).toBe(2);
    expect(timer.pending()).toBe(0);
});

test('импорт сохраняет прежнюю работу и создаёт проект с готовой сценой', async () => {
    const { context, stores } = createHarness();
    const adapter = createAdapter([PROJECT_TWO], { 2: storedDocument(context, 0) });
    const timer = createTimer();
    const session = createProjectsSession({ context, adapter, defer: timer.defer });
    await session.start();
    const imported = {
        ...documentWith(1),
        canvas: { width: 800, height: 600, background: '#ffffff' },
    };
    await session.createFromDocument('Фото', async () => {
        drawOnce(stores, 1);
        return imported;
    });
    expect(adapter.saves[0]?.id).toBe(2);
    expect(objectsIn(adapter.saves[0]?.document ?? '')).toBe(1);
    expect(JSON.parse(adapter.creates[0]?.document ?? '')).toMatchObject({
        canvas: imported.canvas,
    });
    expect(stores.document.document).toEqual(imported);
    expect(session.state.current.value?.name).toBe('Фото');
    session.dispose();
});

test('отказ подготовки изображения сохраняет текущий проект и не создаёт пустой', async () => {
    const { context, stores, messages } = createHarness();
    const adapter = createAdapter([PROJECT_TWO], { 2: storedDocument(context, 1) });
    const session = createProjectsSession({ context, adapter });
    await session.start();
    const before = stores.document.document;
    await session.createFromDocument('Фото', () => Promise.reject(new Error('Файл повреждён')));
    expect(adapter.creates).toHaveLength(0);
    expect(stores.document.document).toEqual(before);
    expect(session.state.current.value?.id).toBe(2);
    expect(messages).toContain('Файл повреждён');
    session.dispose();
});

test('поздняя загрузка изображения не заменяет выбранный позже проект', async () => {
    const { context, stores } = createHarness();
    const adapter = createAdapter([]);
    const session = createProjectsSession({ context, adapter });
    let release: (document: EditorDocument) => void = () => undefined;
    const importing = session.createFromDocument(
        'Фото',
        () =>
            new Promise((resolve) => {
                release = resolve;
            }),
    );
    await session.create('Поздний выбор');
    release(documentWith(1));
    await importing;
    expect(session.state.current.value?.name).toBe('Поздний выбор');
    expect(stores.document.document.objects).toHaveLength(0);
    expect(adapter.creates).toHaveLength(1);
    session.dispose();
});
