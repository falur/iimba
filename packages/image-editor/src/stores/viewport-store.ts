import { defineStore } from 'pinia';
import { ref } from 'vue';

/**
 * Область просмотра: масштаб холста и его смещение внутри рабочей области,
 * а также размер самой области. Пересчёты — вписывание холста, пределы
 * масштаба, перевод координат — живут в рендерере: стор только хранит
 * состояние.
 */
export const useViewportStore = defineStore('image-editor-viewport', () => {
    const scale = ref(1);
    const offsetX = ref(0);
    const offsetY = ref(0);
    const containerWidth = ref(0);
    const containerHeight = ref(0);
    const touchMode = ref<'pan' | 'select'>('pan');

    function setScale(next: number): void {
        scale.value = next;
    }

    function setOffset(x: number, y: number): void {
        offsetX.value = x;
        offsetY.value = y;
    }

    function setContainerSize(width: number, height: number): void {
        containerWidth.value = width;
        containerHeight.value = height;
    }

    return {
        scale,
        offsetX,
        offsetY,
        containerWidth,
        containerHeight,
        touchMode,
        setScale,
        setOffset,
        setContainerSize,
    };
});

/** Стор области просмотра этого редактора. */
export type ViewportStore = ReturnType<typeof useViewportStore>;
