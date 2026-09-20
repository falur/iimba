import { defineStore } from 'pinia';
import { markRaw, ref } from 'vue';
import type { CanvasTool, CanvasToolPointer } from '../core/canvas-tools';
import { CanvasToolRegistry, DEFAULT_CANVAS_CURSOR } from '../core/canvas-tools';

/**
 * Инструменты холста в реактивной оболочке. Собственной логики у стора нет:
 * он делает выбранный инструмент и его курсор видимыми интерфейсу и передаёт
 * вызовы реестру. Сам реестр остаётся чистым и проверяется тестами без
 * браузера.
 */
export const useToolStore = defineStore('image-editor-tools', () => {
    const registry = markRaw(new CanvasToolRegistry());

    const activeToolId = ref<string | null>(null);
    const cursor = ref(DEFAULT_CANVAS_CURSOR);

    function sync(): void {
        activeToolId.value = registry.activeToolId;
        cursor.value = registry.activeTool?.cursor ?? DEFAULT_CANVAS_CURSOR;
    }

    return {
        registry,
        activeToolId,
        cursor,
        /** Зарегистрировать инструмент; откат снимает и его, и выбор. */
        register(tool: CanvasTool): () => void {
            const teardown = registry.register(tool);

            return () => {
                teardown();
                sync();
            };
        },
        /** Выбрать инструмент или вернуть холст в режим выделения значением `null`. */
        activate(id: string | null): void {
            registry.activate(id);
            sync();
        },
        isActive(id: string): boolean {
            return activeToolId.value === id;
        },
        /**
         * Курсор над холстом. Кисть и ластик меняют его вслед за толщиной,
         * поэтому он живёт отдельно от самого инструмента.
         */
        setCursor(value: string): void {
            cursor.value = value;
        },
        cancelAction(): void {
            registry.cancelAction();
        },
        pointerDown(pointer: CanvasToolPointer): void {
            registry.pointerDown(pointer);
        },
        pointerMove(pointer: CanvasToolPointer): void {
            registry.pointerMove(pointer);
        },
        pointerUp(pointer: CanvasToolPointer): void {
            registry.pointerUp(pointer);
        },
        doubleClick(pointer: CanvasToolPointer): void {
            registry.doubleClick(pointer);
        },
        handleKey(key: string): boolean {
            if (key === 'Escape' && registry.activeToolId !== null) {
                registry.activate(null);
                sync();
                return true;
            }
            return registry.handleKey(key);
        },
        /** Уничтожение редактора: незавершённое действие отменяется, выбора не остаётся. */
        destroy(): void {
            registry.destroy();
            sync();
        },
    };
});

/** Стор инструментов холста этого редактора. */
export type ToolStore = ReturnType<typeof useToolStore>;
