import { expect, test } from 'vitest';
import { addObject } from '../src/core/commands';
import { createEmptyDocument, createSceneObject } from '../src/core/document';
import type { EditorContext, EditorPlugin } from '../src/core/plugins';
import { createEditor } from '../src/index';

/** Контейнер редактора на странице. */
function mountPoint(): HTMLElement {
    const container = document.createElement('div');

    document.body.append(container);

    return container;
}

test('редактор монтируется в контейнер и снимается с него без следа', () => {
    const container = mountPoint();
    const editor = createEditor(container);

    expect(container.innerHTML).not.toBe('');

    editor.destroy();

    expect(container.innerHTML).toBe('');
});

test('повторное уничтожение ничего не ломает', () => {
    const editor = createEditor(mountPoint());

    editor.destroy();

    expect(() => editor.destroy()).not.toThrow();
});

test('переданный документ становится документом редактора', () => {
    const container = mountPoint();
    const seen: number[] = [];

    const editor = createEditor(container, {
        document: createEmptyDocument({ width: 640, height: 480 }),
        plugins: [
            {
                id: 'наблюдатель',
                setup(context: EditorContext) {
                    seen.push(context.document.document.canvas.width);
                },
            },
        ],
    });

    expect(seen).toEqual([640]);

    editor.destroy();
});

test('плагины ставятся при монтировании и снимаются при уничтожении', () => {
    const container = mountPoint();
    const events: string[] = [];

    const plugin: EditorPlugin = {
        id: 'жизненный-цикл',
        setup(context: EditorContext) {
            context.on('document:changed', (value) => {
                events.push(`документ:${value.objects.length}`);
            });
            context.on('selection:changed', (ids) => {
                events.push(`выделение:${ids.length}`);
            });
            context.on('editor:destroyed', () => {
                events.push('уничтожен');
            });

            return () => {
                events.push('откат');
            };
        },
    };

    const editor = createEditor(container, { plugins: [plugin] });

    editor.destroy();

    expect(events).toEqual(['уничтожен', 'откат']);
});

test('после уничтожения изменения документа плагину уже не приходят', async () => {
    const container = mountPoint();
    const events: string[] = [];
    let seenContext: EditorContext | null = null;

    const editor = createEditor(container, {
        plugins: [
            {
                id: 'слушатель',
                setup(context: EditorContext) {
                    seenContext = context;

                    context.on('document:changed', () => {
                        events.push('изменение');
                    });
                },
            },
        ],
    });

    const context = seenContext as EditorContext | null;

    context?.document.apply((value) =>
        addObject(value, createSceneObject({ id: 'a', type: 'rect', data: null })),
    );

    expect(events).toEqual(['изменение']);

    editor.destroy();

    context?.document.apply((value) =>
        addObject(value, createSceneObject({ id: 'b', type: 'rect', data: null })),
    );

    expect(events).toEqual(['изменение']);
});
