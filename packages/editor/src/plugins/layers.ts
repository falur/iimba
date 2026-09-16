import { moveObject, removeObject, updateObject } from '../core/commands.ts';
import type { SceneObject } from '../core/document.ts';
import type { EditorPlugin } from '../core/plugins.ts';
import { button, clear, element } from '../shell/elements.ts';
import { listedLayers, toDocumentIndex } from './support/layer-order.ts';

/**
 * Плагин слоёв: список объектов сверху вниз с перетаскиванием, видимостью,
 * блокировкой, переименованием и удалением.
 */
export function layersPlugin(): EditorPlugin {
    return {
        id: 'слои',
        setup(context) {
            const panel = element('div', { className: 'flex flex-col gap-1' });
            let draggedId: string | null = null;

            function render(): void {
                clear(panel);

                const objects = context.store.getDocument().objects;

                if (objects.length === 0) {
                    panel.append(
                        element('p', {
                            className: 'text-xs text-slate-400',
                            text: 'Слоёв пока нет: добавьте изображение или надпись.',
                        }),
                    );

                    return;
                }

                listedLayers(objects).forEach((object, listIndex) => {
                    panel.append(renderRow(object, listIndex, objects.length));
                });
            }

            function renderRow(object: SceneObject, listIndex: number, count: number): HTMLElement {
                const isSelected = context.selection.isSelected(object.id);
                const row = element('div', {
                    className: `flex items-center gap-1 rounded-md border px-2 py-1 ${
                        isSelected
                            ? 'border-indigo-400 bg-slate-700'
                            : 'border-transparent hover:bg-slate-700/50'
                    }`,
                });

                row.draggable = true;

                row.addEventListener('dragstart', () => {
                    draggedId = object.id;
                });
                row.addEventListener('dragover', (event) => event.preventDefault());
                row.addEventListener('drop', (event) => {
                    event.preventDefault();

                    if (draggedId === null || draggedId === object.id) {
                        return;
                    }

                    const moved = draggedId;

                    draggedId = null;
                    context.store.transact((document) =>
                        moveObject(document, moved, toDocumentIndex(listIndex, count)),
                    );
                });

                const name = element('span', {
                    className: `min-w-0 flex-1 cursor-pointer truncate text-sm ${
                        object.isVisible ? 'text-slate-100' : 'text-slate-500'
                    }`,
                    text: object.name,
                    title: 'Двойной щелчок — переименовать',
                });

                name.addEventListener('click', () => context.selection.select([object.id]));
                name.addEventListener('dblclick', () => startRename(object, name));

                row.append(
                    name,
                    button(object.isVisible ? '👁' : '🚫', () => {
                        change(object.id, { isVisible: !object.isVisible });
                    }, object.isVisible ? 'Скрыть слой' : 'Показать слой'),
                    button(object.isLocked ? '🔒' : '🔓', () => {
                        change(object.id, { isLocked: !object.isLocked });
                    }, object.isLocked ? 'Разблокировать слой' : 'Заблокировать слой'),
                    button('✕', () => {
                        context.store.transact((document) => removeObject(document, object.id));
                    }, 'Удалить слой'),
                );

                return row;
            }

            function startRename(object: SceneObject, label: HTMLElement): void {
                const editor = element('input', {
                    className:
                        'min-w-0 flex-1 rounded-md border border-indigo-400 bg-slate-900 px-1 text-sm text-slate-100',
                });

                editor.value = object.name;
                label.replaceWith(editor);
                editor.focus();
                editor.select();

                const finish = (isSaved: boolean): void => {
                    const value = editor.value.trim();

                    if (isSaved && value !== '' && value !== object.name) {
                        change(object.id, { name: value });

                        return;
                    }

                    render();
                };

                editor.addEventListener('blur', () => finish(true));
                editor.addEventListener('keydown', (event) => {
                    if (event.key === 'Enter') {
                        finish(true);
                    }

                    if (event.key === 'Escape') {
                        finish(false);
                    }
                });
            }

            function change(id: string, changes: Partial<SceneObject>): void {
                context.store.transact((document) => updateObject(document, id, changes));
            }

            context.registry.registerPanel({
                id: 'слои',
                title: 'Слои',
                order: 0,
                render: () => panel,
            });

            const disposers = [
                context.store.subscribe(() => render()),
                context.selection.subscribe(() => render()),
            ];

            render();

            return () => {
                for (const dispose of disposers) {
                    dispose();
                }
            };
        },
    };
}
