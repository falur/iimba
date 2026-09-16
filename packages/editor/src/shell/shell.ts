import type { SceneObject } from '../core/document.ts';
import type { Disposer } from '../core/events.ts';
import type { InspectorSection, PanelContribution, ToolbarItem } from '../core/plugins.ts';
import { button, clear, element, tab } from './elements.ts';

/**
 * Оболочка редактора: верхний тулбар, док панелей с инспектором и контейнер холста.
 * На узком экране док уезжает в нижний лист с переключателем вкладок.
 */
export type Shell = {
    readonly root: HTMLElement;
    readonly canvasContainer: HTMLDivElement;
    setToolbarItems(items: readonly ToolbarItem[]): void;
    setPanels(panels: readonly PanelContribution[]): void;
    setInspector(sections: readonly InspectorSection[], object: SceneObject | null): void;
    /** Показывает пользователю сообщение: отказ, предупреждение, итог операции. */
    notify(message: string): void;
    /** Задаёт вопрос с двумя ответами и ждёт выбора. */
    ask(question: string, confirmLabel: string, cancelLabel: string): Promise<boolean>;
    isFullscreen(): boolean;
    toggleFullscreen(): Promise<void>;
    destroy(): void;
};

/** Ширина, с которой док помещается рядом с холстом. */
const wideScreenQuery = '(min-width: 768px)';

export function createShell(container: HTMLElement): Shell {
    const root = element('div', {
        className: 'relative flex h-full w-full flex-col overflow-hidden bg-slate-900 text-slate-100',
    });

    const toolbar = element('header', {
        className:
            'flex shrink-0 items-center gap-2 overflow-x-auto border-b border-slate-700 bg-slate-800 px-3 py-2',
    });

    const body = element('div', { className: 'relative flex min-h-0 flex-1' });
    const canvasContainer = element('div', {
        className: 'relative min-w-0 flex-1 touch-none bg-slate-900',
    });

    const dock = element('aside', {
        className: 'hidden w-72 shrink-0 border-l border-slate-700 bg-slate-800 md:flex md:flex-col',
    });

    const sheet = element('div', {
        className:
            'absolute inset-x-0 bottom-0 z-20 hidden max-h-[60%] flex-col rounded-t-xl border-t border-slate-700 bg-slate-800 shadow-lg md:hidden',
    });

    const panelsHost = element('div', { className: 'flex min-h-0 flex-1 flex-col' });
    const tabs = element('nav', {
        className: 'flex shrink-0 items-center gap-1 overflow-x-auto border-b border-slate-700 px-2',
    });
    const panelBody = element('div', { className: 'min-h-0 flex-1 overflow-y-auto p-3 text-sm' });

    const notices = element('div', {
        className: 'pointer-events-none absolute inset-x-0 top-2 z-30 flex flex-col items-center gap-2 px-3',
    });

    panelsHost.append(tabs, panelBody);
    body.append(canvasContainer, dock, sheet);
    root.append(toolbar, body, notices);
    container.append(root);

    const disposers: Disposer[] = [];
    const wideScreen = window.matchMedia(wideScreenQuery);

    let panels: readonly PanelContribution[] = [];
    let inspectorSections: readonly InspectorSection[] = [];
    let inspectorObject: SceneObject | null = null;
    let activeTab: string | null = null;
    /** Разметка панели переиспользуется: перерисовка сбрасывала бы её состояние и фокус. */
    const panelNodes = new Map<string, HTMLElement>();
    let isSheetOpen = false;
    let isFallbackFullscreen = false;

    const inspectorTabId = 'свойства';

    const sheetToggle = button('Панели', () => {
        isSheetOpen = !isSheetOpen;
        placePanels();
    }, 'Показать или скрыть панели');

    sheetToggle.classList.add('md:hidden', 'ml-auto');

    function availableTabs(): readonly { readonly id: string; readonly title: string }[] {
        const fromPanels = panels.map((panel) => ({ id: panel.id, title: panel.title }));

        return inspectorObject === null || visibleSections().length === 0
            ? fromPanels
            : [...fromPanels, { id: inspectorTabId, title: 'Свойства' }];
    }

    function visibleSections(): readonly InspectorSection[] {
        const object = inspectorObject;

        return object === null
            ? []
            : inspectorSections.filter((section) => section.appliesTo(object));
    }

    function renderTabs(): void {
        const items = availableTabs();

        if (items.length === 0) {
            activeTab = null;
        } else if (activeTab === null || !items.some((item) => item.id === activeTab)) {
            activeTab = items[0]?.id ?? null;
        }

        clear(tabs);

        for (const item of items) {
            tabs.append(
                tab(item.title, item.id === activeTab, () => {
                    activeTab = item.id;
                    renderTabs();
                    renderPanelBody();
                }),
            );
        }
    }

    function renderPanelBody(): void {
        clear(panelBody);

        if (activeTab === inspectorTabId) {
            const object = inspectorObject;

            if (object === null) {
                return;
            }

            for (const section of visibleSections()) {
                const block = element('section', { className: 'mb-4 last:mb-0' });

                block.append(
                    element('h3', {
                        className: 'mb-2 text-xs uppercase tracking-wide text-slate-400',
                        text: section.title,
                    }),
                    section.render(object),
                );
                panelBody.append(block);
            }

            return;
        }

        const panel = panels.find((item) => item.id === activeTab);

        if (panel === undefined) {
            return;
        }

        const existing = panelNodes.get(panel.id) ?? panel.render();

        panelNodes.set(panel.id, existing);
        panelBody.append(existing);
    }

    /** Кладёт панели в док на широком экране и в нижний лист на узком. */
    function placePanels(): void {
        if (wideScreen.matches) {
            dock.append(panelsHost);
            sheet.classList.add('hidden');
            dock.classList.toggle('md:hidden', availableTabs().length === 0);

            return;
        }

        sheet.append(panelsHost);
        sheet.classList.toggle('hidden', !isSheetOpen || availableTabs().length === 0);
        sheet.classList.toggle('flex', isSheetOpen && availableTabs().length > 0);
    }

    function refreshPanels(): void {
        renderTabs();
        renderPanelBody();
        placePanels();
    }

    const onScreenChange = (): void => {
        placePanels();
    };

    wideScreen.addEventListener('change', onScreenChange);
    disposers.push(() => wideScreen.removeEventListener('change', onScreenChange));

    const onFullscreenChange = (): void => {
        if (document.fullscreenElement === null && !isFallbackFullscreen) {
            applyFallbackFullscreen(false);
        }
    };

    document.addEventListener('fullscreenchange', onFullscreenChange);
    disposers.push(() => document.removeEventListener('fullscreenchange', onFullscreenChange));

    /** Запасной полный экран: разметкой, там где браузер Fullscreen API не даёт. */
    function applyFallbackFullscreen(isOn: boolean): void {
        isFallbackFullscreen = isOn;
        root.classList.toggle('fixed', isOn);
        root.classList.toggle('inset-0', isOn);
        root.classList.toggle('z-50', isOn);
    }

    refreshPanels();

    return {
        root,
        canvasContainer,
        setToolbarItems(items: readonly ToolbarItem[]): void {
            clear(toolbar);

            for (const item of items) {
                const node = item.render();

                node.title = item.title;
                toolbar.append(node);
            }

            toolbar.append(sheetToggle);
        },
        setPanels(next: readonly PanelContribution[]): void {
            panels = next;
            panelNodes.clear();
            refreshPanels();
        },
        setInspector(sections: readonly InspectorSection[], object: SceneObject | null): void {
            inspectorSections = sections;
            inspectorObject = object;
            refreshPanels();
        },
        notify(message: string): void {
            const notice = element('div', {
                className:
                    'pointer-events-auto max-w-md rounded-md border border-slate-600 bg-slate-800 px-3 py-2 text-sm text-slate-100 shadow-lg',
                text: message,
            });

            notices.append(notice);
            window.setTimeout(() => notice.remove(), 6000);
        },
        ask(question: string, confirmLabel: string, cancelLabel: string): Promise<boolean> {
            return new Promise<boolean>((resolve) => {
                const backdrop = element('div', {
                    className:
                        'absolute inset-0 z-40 flex items-center justify-center bg-slate-950/70 p-4',
                });
                const dialog = element('div', {
                    className:
                        'w-full max-w-sm rounded-lg border border-slate-700 bg-slate-800 p-4 shadow-xl',
                });
                const actions = element('div', { className: 'mt-4 flex justify-end gap-2' });

                function answer(value: boolean): void {
                    backdrop.remove();
                    resolve(value);
                }

                actions.append(
                    button(cancelLabel, () => answer(false)),
                    button(confirmLabel, () => answer(true)),
                );
                dialog.append(
                    element('p', { className: 'text-sm text-slate-100', text: question }),
                    actions,
                );
                backdrop.append(dialog);
                root.append(backdrop);
            });
        },
        isFullscreen(): boolean {
            return document.fullscreenElement === root || isFallbackFullscreen;
        },
        async toggleFullscreen(): Promise<void> {
            if (document.fullscreenElement === root) {
                await document.exitFullscreen();

                return;
            }

            if (isFallbackFullscreen) {
                applyFallbackFullscreen(false);

                return;
            }

            if (typeof root.requestFullscreen !== 'function') {
                applyFallbackFullscreen(true);

                return;
            }

            try {
                await root.requestFullscreen();
            } catch {
                applyFallbackFullscreen(true);
            }
        },
        destroy(): void {
            for (const dispose of disposers.reverse()) {
                dispose();
            }

            disposers.length = 0;
            root.remove();
        },
    };
}
