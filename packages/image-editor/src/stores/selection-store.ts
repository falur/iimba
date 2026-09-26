import { defineStore } from 'pinia';
import { computed, ref } from 'vue';

/**
 * Выделение сцены. Стор только хранит, кто выделен: что с этим делать, решают
 * рендерер и плагины.
 */
export const useSelectionStore = defineStore('image-editor-selection', () => {
    const selectedIds = ref<string[]>([]);

    const hasSelection = computed(() => selectedIds.value.length > 0);

    /** Единственный выделенный объект: тулбар показывает свойства именно его. */
    const singleSelectedId = computed(() =>
        selectedIds.value.length === 1 ? selectedIds.value[0] : null,
    );

    function isSelected(id: string): boolean {
        return selectedIds.value.includes(id);
    }

    function select(ids: readonly string[]): void {
        selectedIds.value = [...ids];
    }

    function toggle(id: string): void {
        selectedIds.value = isSelected(id)
            ? selectedIds.value.filter((selected) => selected !== id)
            : [...selectedIds.value, id];
    }

    function clear(): void {
        selectedIds.value = [];
    }

    return { selectedIds, hasSelection, singleSelectedId, isSelected, select, toggle, clear };
});

/** Стор выделения этого редактора. */
export type SelectionStore = ReturnType<typeof useSelectionStore>;
