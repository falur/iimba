/** Один экземпляр редактора на текущий контейнер после навигации Livewire. */
export function registerEditorNavigation(
    page: Document,
    mount: (container: HTMLElement) => { destroy(): void },
): () => void {
    let container: HTMLElement | null = null;
    let editor: { destroy(): void } | null = null;

    const destroy = (): void => {
        editor?.destroy();
        editor = null;
        container = null;
    };

    const refresh = (): void => {
        const next = page.querySelector<HTMLElement>('[data-image-editor]');

        if (next === container) {
            return;
        }

        destroy();

        if (next !== null) {
            editor = mount(next);
            container = next;
        }
    };

    page.addEventListener('livewire:navigating', destroy);
    page.addEventListener('livewire:navigated', refresh);
    refresh();

    return () => {
        page.removeEventListener('livewire:navigating', destroy);
        page.removeEventListener('livewire:navigated', refresh);
        destroy();
    };
}
