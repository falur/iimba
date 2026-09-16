import { addObject } from '../../core/commands.ts';
import type { Disposer } from '../../core/events.ts';
import type { EditorPlugin } from '../../core/plugins.ts';
import { button, clear, element, field, input, select, textarea } from '../../shell/elements.ts';
import { createImageObject, imageObjectTypeId } from '../image.ts';
import type { GenerationsSnapshot } from './state.ts';
import { createGenerationsState, defaultPollIntervalMs } from './state.ts';
import type { GenerationImage, GenerationMode, GenerationRecord, GenerationsAdapter } from './types.ts';

export type GenerationsPluginOptions = {
    /** Операции, которыми плагин добирается до генераций: их даёт приложение. */
    readonly adapter: GenerationsAdapter;
    /** Как часто спрашивать состояние запущенной генерации. */
    readonly pollIntervalMs?: number;
    readonly mode?: GenerationMode;
};

/**
 * Плагин генераций: панель с двумя вкладками. «Мои» — постраничный список готовых
 * генераций со вставкой изображения на холст, «Создать» — форма новой генерации
 * с примерной ценой, статусом запуска и вставкой результата.
 */
export function generationsPlugin(options: GenerationsPluginOptions): EditorPlugin {
    return {
        id: 'генерации',
        setup(context) {
            const state = createGenerationsState({
                adapter: options.adapter,
                pollIntervalMs: options.pollIntervalMs ?? defaultPollIntervalMs,
                ...(options.mode === undefined ? {} : { mode: options.mode }),
            });

            const panel = element('div', { className: 'flex flex-col gap-3' });
            const tabs = element('div', { className: 'flex gap-1' });
            const body = element('div');

            let activeTab: 'мои' | 'создать' = 'создать';
            let isListLoaded = false;

            panel.append(tabs, body);

            function insert(image: GenerationImage, name: string): void {
                if (context.registry.getObjectType(imageObjectTypeId) === null) {
                    context.events.emit('editor:notice', {
                        message: 'Вставить изображение некуда: плагин изображения не подключён.',
                    });

                    return;
                }

                context.store.transact((document) =>
                    addObject(
                        document,
                        createImageObject(
                            {
                                src: image.url,
                                naturalWidth: image.width,
                                naturalHeight: image.height,
                            },
                            document.canvas,
                            name,
                        ),
                    ),
                );
            }

            function renderTabs(): void {
                clear(tabs);

                for (const tab of [
                    { id: 'мои', title: 'Мои' },
                    { id: 'создать', title: 'Создать' },
                ] as const) {
                    const node = button(tab.title, () => {
                        activeTab = tab.id;

                        if (tab.id === 'мои' && !isListLoaded) {
                            isListLoaded = true;
                            void state.loadMore();
                        }

                        render();
                    });

                    node.classList.toggle('bg-indigo-500', activeTab === tab.id);
                    node.classList.toggle('border-indigo-400', activeTab === tab.id);
                    tabs.append(node);
                }
            }

            function renderGenerationCard(
                generation: GenerationRecord,
                isStatusShown: boolean,
            ): HTMLElement {
                const card = element('div', {
                    className: 'rounded-md border border-slate-600 p-2',
                });

                card.append(
                    element('p', {
                        className: 'mb-1 line-clamp-2 text-xs text-slate-300',
                        text: generation.prompt,
                    }),
                    element('p', {
                        className: 'mb-2 text-xs text-slate-500',
                        text: isStatusShown
                            ? `${generation.modelName} · ${generation.statusLabel}`
                            : generation.modelName,
                    }),
                );

                if (generation.failureMessage !== null) {
                    card.append(
                        element('p', {
                            className: 'mb-2 text-xs text-amber-300',
                            text: generation.failureMessage,
                        }),
                    );
                }

                if (generation.images.length > 0) {
                    const images = element('div', { className: 'flex flex-wrap gap-2' });

                    generation.images.forEach((image, index) => {
                        const preview = element('button', {
                            className:
                                'h-16 w-16 overflow-hidden rounded border border-slate-600 hover:border-indigo-400',
                            title: 'Вставить изображение на холст',
                            type: 'button',
                        });
                        const picture = element('img', { className: 'h-full w-full object-cover' });

                        picture.src = image.url;
                        picture.alt = `Изображение генерации ${generation.id}`;
                        picture.crossOrigin = 'anonymous';
                        preview.append(picture);
                        preview.addEventListener('click', () =>
                            insert(image, `Генерация ${generation.id}-${index + 1}`),
                        );
                        images.append(preview);
                    });

                    card.append(images);
                }

                return card;
            }

            function renderList(snapshot: GenerationsSnapshot): void {
                if (snapshot.listed.length === 0) {
                    body.append(
                        element('p', {
                            className: 'text-xs text-slate-400',
                            text: snapshot.isListLoading
                                ? 'Загружаем ваши генерации…'
                                : 'Готовых генераций пока нет.',
                        }),
                    );

                    return;
                }

                const list = element('div', { className: 'flex flex-col gap-2' });

                for (const generation of snapshot.listed) {
                    list.append(renderGenerationCard(generation, false));
                }

                body.append(list);

                if (snapshot.nextCursor !== null) {
                    body.append(
                        button(
                            snapshot.isListLoading ? 'Загружаем…' : 'Показать ещё',
                            () => void state.loadMore(),
                        ),
                    );
                }
            }

            function renderForm(snapshot: GenerationsSnapshot): void {
                if (snapshot.models.length === 0) {
                    body.append(
                        element('p', {
                            className: 'text-xs text-slate-400',
                            text: 'Доступных моделей пока нет.',
                        }),
                    );

                    return;
                }

                const form = element('div');

                form.append(
                    field(
                        'Модель',
                        select(
                            snapshot.models.map((model) => ({
                                value: String(model.id),
                                title: model.name,
                            })),
                            String(snapshot.selectedModelId ?? ''),
                            (value) => {
                                state.selectModel(Number(value));
                                void state.estimate();
                            },
                        ),
                    ),
                    field(
                        'Промпт',
                        textarea(snapshot.prompt, (value) => {
                            state.setPrompt(value);
                            void state.estimate();
                        }),
                    ),
                );

                const model = snapshot.models.find((item) => item.id === snapshot.selectedModelId);

                for (const parameter of model?.parameters ?? []) {
                    const chosen =
                        snapshot.parameters.find((item) => item.name === parameter.name)?.value ?? '';

                    form.append(
                        field(
                            parameter.title,
                            select(
                                parameter.values.map((value) => ({ value, title: value })),
                                chosen,
                                (value) => {
                                    state.setParameter(parameter.name, value);
                                    void state.estimate();
                                },
                            ),
                        ),
                    );
                }

                if ((model?.maxImages ?? 1) > 1) {
                    form.append(
                        field(
                            'Количество изображений',
                            input('number', String(snapshot.imagesCount), (value) => {
                                state.setImagesCount(Number(value));
                                void state.estimate();
                            }),
                        ),
                    );
                }

                form.append(
                    element('p', {
                        className: 'mb-2 text-xs text-slate-400',
                        text:
                            snapshot.estimatedPrice === null
                                ? 'Примерная цена пока неизвестна.'
                                : `Примерная цена: ${formatPrice(snapshot.estimatedPrice)}${
                                      snapshot.resultSize === null
                                          ? ''
                                          : ` за ${snapshot.resultSize.width}×${snapshot.resultSize.height}`
                                  }.`,
                    }),
                    button(
                        snapshot.launch === 'отправка' ? 'Запускаем…' : 'Запустить генерацию',
                        () => void state.start(),
                    ),
                );

                if (snapshot.refusalMessage !== null) {
                    form.append(
                        element('p', {
                            className: 'mt-2 text-xs text-amber-300',
                            text: snapshot.refusalMessage,
                        }),
                    );
                }

                body.append(form);

                if (snapshot.started.length > 0) {
                    const started = element('div', { className: 'mt-3 flex flex-col gap-2' });

                    started.append(
                        element('h4', {
                            className: 'text-xs uppercase tracking-wide text-slate-400',
                            text: 'Запущенные генерации',
                        }),
                    );

                    for (const generation of snapshot.started) {
                        started.append(renderGenerationCard(generation, true));
                    }

                    body.append(started);
                }
            }

            function render(): void {
                const snapshot = state.getSnapshot();

                renderTabs();
                clear(body);

                if (snapshot.error !== null) {
                    body.append(
                        element('p', {
                            className: 'mb-2 text-xs text-amber-300',
                            text: snapshot.error,
                        }),
                    );
                }

                if (activeTab === 'мои') {
                    renderList(snapshot);

                    return;
                }

                renderForm(snapshot);
            }

            context.registry.registerPanel({
                id: 'генерации',
                title: 'Генерации',
                order: 10,
                render: () => panel,
            });

            const disposers: Disposer[] = [state.subscribe(() => render())];

            render();
            void state.loadModels();

            return () => {
                for (const dispose of disposers) {
                    dispose();
                }

                state.destroy();
            };
        },
    };
}

/** Цена приходит в копейках, а пользователю показывается рублями. */
export function formatPrice(kopecks: number): string {
    const rubles = kopecks / 100;

    return `${Number.isInteger(rubles) ? String(rubles) : rubles.toFixed(2)} ₽`;
}
