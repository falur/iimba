import assert from 'node:assert/strict';
import { test } from 'node:test';

import { createDocument } from './document.ts';
import { createEventBus } from './events.ts';
import type { EditorContext, EditorPlugin, SceneObjectDefinition } from './plugins.ts';
import { createExtensionRegistry, setupPlugins } from './plugins.ts';
import { createSelection } from './selection.ts';
import { createEditorStore } from './store.ts';
import type { EditorView } from './viewport.ts';

function context(): EditorContext {
    const store = createEditorStore(createDocument());

    return {
        store,
        selection: createSelection(store),
        registry: createExtensionRegistry(),
        events: createEventBus(),
        view: viewStub(),
    };
}

/** Вид сцены плагинам этого теста не нужен: его вызов означал бы ошибку. */
function viewStub(): EditorView {
    const fail = (): never => {
        throw new Error('Тест реестра вид сцены не трогает');
    };

    return {
        fit: fail,
        getViewport: fail,
        setViewport: fail,
        zoomBy: fail,
        exportImage: fail,
        getScreenRect: fail,
        getOverlayElement: fail,
    };
}

function objectType(type: string): SceneObjectDefinition {
    return {
        type,
        serialize: (payload) => payload,
        deserialize: (raw) => raw,
    };
}

/** Панель без разметки: ядро её не рисует, поэтому отрисовку тест не вызывает. */
function panel(id: string, order?: number) {
    return {
        id,
        title: id,
        ...(order === undefined ? {} : { order }),
        render: () => {
            throw new Error('Ядро не рисует вклад плагина');
        },
    };
}

test('настройка плагина вносит его вклад, а откат снимает весь вклад целиком', () => {
    const editor = context();
    let ownCleanup = 0;

    const plugin: EditorPlugin = {
        id: 'проба',
        setup(given) {
            given.registry.registerObjectType(objectType('проба:объект'));
            given.registry.registerPanel(panel('проба:панель'));
            given.registry.registerToolbarItem({ id: 'проба:кнопка', title: 'Проба', render: () => {
                throw new Error('Ядро не рисует вклад плагина');
            } });

            return () => {
                ownCleanup += 1;
            };
        },
    };

    const dispose = setupPlugins(editor, [plugin]);

    assert.equal(editor.registry.getObjectType('проба:объект')?.type, 'проба:объект');
    assert.equal(editor.registry.getPanels().length, 1);
    assert.equal(editor.registry.getToolbarItems().length, 1);

    dispose();

    assert.equal(editor.registry.getObjectType('проба:объект'), null);
    assert.equal(editor.registry.getPanels().length, 0);
    assert.equal(editor.registry.getToolbarItems().length, 0);
    assert.equal(ownCleanup, 1);
});

test('плагин без собственного отката снимается так же полно', () => {
    const editor = context();
    const dispose = setupPlugins(editor, [
        {
            id: 'молчаливый',
            setup(given) {
                given.registry.registerInspectorSection({
                    id: 'молчаливый:раздел',
                    title: 'Раздел',
                    appliesTo: () => true,
                    render: () => {
                        throw new Error('Ядро не рисует вклад плагина');
                    },
                });
            },
        },
    ]);

    assert.equal(editor.registry.getInspectorSections().length, 1);

    dispose();

    assert.equal(editor.registry.getInspectorSections().length, 0);
});

test('вклад выстраивается по объявленному порядку, а равный сохраняет порядок регистрации', () => {
    const editor = context();

    setupPlugins(editor, [
        {
            id: 'первый',
            setup(given) {
                given.registry.registerPanel(panel('поздняя', 10));
                given.registry.registerPanel(panel('без порядка'));
            },
        },
        {
            id: 'второй',
            setup(given) {
                given.registry.registerPanel(panel('ранняя', -10));
                given.registry.registerPanel(panel('вторая без порядка'));
            },
        },
    ]);

    assert.deepEqual(
        editor.registry.getPanels().map((item) => item.id),
        ['ранняя', 'без порядка', 'вторая без порядка', 'поздняя'],
    );
});

test('дважды объявленный тип объекта и повтор плагина — ошибка, а не тихая подмена', () => {
    const editor = context();

    editor.registry.registerObjectType(objectType('занятый'));

    assert.throws(
        () => editor.registry.registerObjectType(objectType('занятый')),
        /уже зарегистрирован/,
    );

    assert.throws(
        () =>
            setupPlugins(editor, [
                { id: 'повтор', setup: () => {} },
                { id: 'повтор', setup: () => {} },
            ]),
        /передан дважды/,
    );
});

test('событие доходит до подписчика, пока тот не отписался', () => {
    const events = createEventBus();
    const seen: number[] = [];
    const unsubscribe = events.on('selection:changed', ({ selected }) => seen.push(selected.length));

    events.emit('selection:changed', { selected: ['первый'] });
    unsubscribe();
    events.emit('selection:changed', { selected: [] });

    assert.deepEqual(seen, [1]);
});
