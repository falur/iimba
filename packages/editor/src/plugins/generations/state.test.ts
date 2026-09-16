import assert from 'node:assert/strict';
import { test } from 'node:test';

import type { Scheduler } from './state.ts';
import { createGenerationsState } from './state.ts';
import type {
    GenerationModel,
    GenerationPage,
    GenerationRecord,
    GenerationsAdapter,
    GenerationStatus,
    StartResult,
} from './types.ts';

/** Очередь отложенных вызовов вместо настоящего времени. */
function manualScheduler(): { readonly schedule: Scheduler; run(): Promise<void>; pending(): number } {
    let queue: (() => void)[] = [];

    return {
        schedule: (callback) => {
            queue.push(callback);

            return () => {
                queue = queue.filter((item) => item !== callback);
            };
        },
        async run(): Promise<void> {
            const current = queue;

            queue = [];

            for (const callback of current) {
                callback();
            }

            await Promise.resolve();
            await Promise.resolve();
            await Promise.resolve();
        },
        pending: () => queue.length,
    };
}

const model: GenerationModel = {
    id: 7,
    name: 'Быстрая модель',
    description: 'Быстрое создание иллюстраций',
    maxImages: 4,
    parameters: [{ name: 'image_size', title: 'Размер', values: ['square_hd', 'portrait_4_3'] }],
    estimatedPrice: 800,
};

function record(status: GenerationStatus, id = 42): GenerationRecord {
    return {
        id,
        status,
        statusLabel: status,
        prompt: 'Кот в скафандре',
        modelName: 'Быстрая модель',
        createdAt: null,
        failureMessage: status === 'failed' ? 'Провайдер отказал. Удержание возвращено.' : null,
        images:
            status === 'succeeded'
                ? [{ url: 'https://хранилище/результат.png', width: 1024, height: 1024 }]
                : [],
    };
}

type StubOptions = {
    readonly statuses?: readonly GenerationStatus[];
    readonly start?: StartResult;
    readonly pages?: readonly GenerationPage[];
};

function stubAdapter(options: StubOptions = {}) {
    const statuses = [...(options.statuses ?? ['succeeded'])];
    const pages = [...(options.pages ?? [{ generations: [], nextCursor: null }])];
    const calls = { models: 0, list: 0, estimate: 0, start: 0, status: 0 };
    const cursors: (string | null)[] = [];

    const adapter: GenerationsAdapter = {
        listModels: async () => {
            calls.models += 1;

            return [model];
        },
        listGenerations: async (cursor) => {
            calls.list += 1;
            cursors.push(cursor);

            return pages.shift() ?? { generations: [], nextCursor: null };
        },
        estimatePrice: async (request) => {
            calls.estimate += 1;

            return {
                estimatedPrice: 800 * request.imagesCount,
                resultSize: { width: 1024, height: 1024 },
            };
        },
        startGeneration: async () => {
            calls.start += 1;

            return options.start ?? { isStarted: true, generationId: 42, refusalMessage: null };
        },
        getGeneration: async () => {
            calls.status += 1;

            return record(statuses.shift() ?? 'succeeded');
        },
    };

    return { adapter, calls, cursors };
}

test('выбор модели подставляет её параметры и объявленную цену', async () => {
    const { adapter } = stubAdapter();
    const state = createGenerationsState({ adapter, schedule: manualScheduler().schedule });

    await state.loadModels();

    const snapshot = state.getSnapshot();

    assert.equal(snapshot.selectedModelId, 7);
    assert.equal(snapshot.estimatedPrice, 800);
    assert.deepEqual(snapshot.parameters, [{ name: 'image_size', value: 'square_hd' }]);
});

test('загрузка моделей сразу объявляет цену за фактические стороны результата', async () => {
    const { adapter, calls } = stubAdapter();
    const state = createGenerationsState({ adapter, schedule: manualScheduler().schedule });

    await state.loadModels();

    assert.equal(calls.estimate, 1, 'цена спрошена у контура, а не взята из каталога');
    assert.deepEqual(state.getSnapshot().resultSize, { width: 1024, height: 1024 });
});

test('примерная цена пересчитывается по текущим значениям формы', async () => {
    const { adapter, calls } = stubAdapter();
    const state = createGenerationsState({ adapter, schedule: manualScheduler().schedule });

    await state.loadModels();
    state.setImagesCount(3);
    await state.estimate();

    assert.equal(calls.estimate, 2);
    assert.equal(state.getSnapshot().estimatedPrice, 2400);
    assert.deepEqual(state.getSnapshot().resultSize, { width: 1024, height: 1024 });
});

test('количество изображений не выходит за предел модели', async () => {
    const { adapter } = stubAdapter();
    const state = createGenerationsState({ adapter, schedule: manualScheduler().schedule });

    await state.loadModels();

    state.setImagesCount(99);
    assert.equal(state.getSnapshot().imagesCount, 4);

    state.setImagesCount(0);
    assert.equal(state.getSnapshot().imagesCount, 1);
});

test('запуск проходит состояния очереди, выполнения и готовности', async () => {
    const timers = manualScheduler();
    const { adapter } = stubAdapter({ statuses: ['queued', 'running', 'succeeded'] });
    const state = createGenerationsState({ adapter, schedule: timers.schedule });

    await state.loadModels();
    state.setPrompt('Кот в скафандре');
    await state.start();

    assert.equal(state.getSnapshot().launch, 'в очереди');
    assert.equal(state.getSnapshot().prompt, '', 'принятый запуск очищает форму');
    assert.equal(state.getSnapshot().started.length, 1);

    await timers.run();
    assert.equal(state.getSnapshot().launch, 'выполняется');

    await timers.run();
    assert.equal(state.getSnapshot().launch, 'готово');
    assert.equal(state.getSnapshot().started[0]?.images.length, 1);
});

test('опрос останавливается, как только генерация завершилась', async () => {
    const timers = manualScheduler();
    const { adapter, calls } = stubAdapter({ statuses: ['queued', 'succeeded'] });
    const state = createGenerationsState({ adapter, schedule: timers.schedule });

    await state.loadModels();
    await state.start();

    await timers.run();
    await timers.run();

    const afterFinish = calls.status;

    assert.equal(state.getSnapshot().launch, 'готово');
    assert.equal(timers.pending(), 0, 'новый опрос не запланирован');

    await timers.run();

    assert.equal(calls.status, afterFinish, 'завершённую генерацию больше не спрашивают');
});

test('ошибка генерации показывается причиной и останавливает опрос', async () => {
    const timers = manualScheduler();
    const { adapter } = stubAdapter({ statuses: ['failed'] });
    const state = createGenerationsState({ adapter, schedule: timers.schedule });

    await state.loadModels();
    await state.start();

    assert.equal(state.getSnapshot().launch, 'ошибка');
    assert.match(state.getSnapshot().started[0]?.failureMessage ?? '', /Удержание возвращено/);
    assert.equal(timers.pending(), 0);
});

test('отказ приходит причиной с мерой и оставляет форму заполненной', async () => {
    const { adapter, calls } = stubAdapter({
        start: {
            isStarted: false,
            generationId: null,
            refusalMessage: 'Не хватает 12 ₽ на балансе. Пополните баланс и повторите запуск.',
        },
    });
    const state = createGenerationsState({ adapter, schedule: manualScheduler().schedule });

    await state.loadModels();
    state.setPrompt('Кот в скафандре');
    await state.start();

    const snapshot = state.getSnapshot();

    assert.equal(snapshot.launch, 'отказ');
    assert.match(snapshot.refusalMessage ?? '', /Не хватает 12 ₽/);
    assert.equal(snapshot.prompt, 'Кот в скафандре');
    assert.equal(snapshot.started.length, 0);
    assert.equal(calls.status, 0, 'отказ ничего не создаёт и опроса не заводит');
});

test('повторный запуск после отказа снимает прежнюю причину', async () => {
    const { adapter } = stubAdapter({
        start: { isStarted: false, generationId: null, refusalMessage: 'Не хватает 12 ₽.' },
    });
    const state = createGenerationsState({ adapter, schedule: manualScheduler().schedule });

    await state.loadModels();
    await state.start();

    assert.equal(state.getSnapshot().launch, 'отказ');

    await state.start();

    assert.equal(state.getSnapshot().refusalMessage, 'Не хватает 12 ₽.');
});

test('перечень догружается страницами по курсору', async () => {
    const { adapter, calls, cursors } = stubAdapter({
        pages: [
            { generations: [record('succeeded', 1), record('succeeded', 2)], nextCursor: 'страница-2' },
            { generations: [record('succeeded', 3)], nextCursor: null },
        ],
    });
    const state = createGenerationsState({ adapter, schedule: manualScheduler().schedule });

    await state.loadMore();

    assert.equal(state.getSnapshot().listed.length, 2);
    assert.equal(state.getSnapshot().nextCursor, 'страница-2');

    await state.loadMore();

    assert.deepEqual(
        state.getSnapshot().listed.map((item) => item.id),
        [1, 2, 3],
    );
    assert.equal(state.getSnapshot().nextCursor, null);
    assert.deepEqual(cursors, [null, 'страница-2']);
    assert.equal(calls.list, 2);
});

test('ошибка адаптера показывается текстом, а не падением панели', async () => {
    const adapter: GenerationsAdapter = {
        listModels: async () => {
            throw new Error('Сервер ответил 500.');
        },
        listGenerations: async () => ({ generations: [], nextCursor: null }),
        estimatePrice: async () => ({ estimatedPrice: null, resultSize: null }),
        startGeneration: async () => ({ isStarted: true, generationId: 1, refusalMessage: null }),
        getGeneration: async () => record('succeeded'),
    };

    const state = createGenerationsState({ adapter, schedule: manualScheduler().schedule });

    await state.loadModels();

    assert.match(state.getSnapshot().error ?? '', /Сервер ответил 500/);
    assert.deepEqual(state.getSnapshot().models, []);
});

test('уничтожение панели снимает запланированный опрос', async () => {
    const timers = manualScheduler();
    const { adapter, calls } = stubAdapter({ statuses: ['queued', 'queued'] });
    const state = createGenerationsState({ adapter, schedule: timers.schedule });

    await state.loadModels();
    await state.start();

    assert.equal(timers.pending(), 1);

    state.destroy();
    await timers.run();

    assert.equal(calls.status, 1, 'после уничтожения состояние больше не спрашивают');
});
