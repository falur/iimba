<script setup lang="ts">
import Konva from 'konva';
import { onMounted, onBeforeUnmount, ref, watch } from 'vue';
import { ImageNode } from './image-node';
import type { ImageAppearance } from './appearance';
const props = defineProps<{
    src: string;
    crossOrigin: boolean;
    appearance: ImageAppearance;
    ratio: number;
}>();
const host = ref<HTMLDivElement | null>(null);
let stage: Konva.Stage | null = null;
let node: ImageNode | null = null;
function render(): void {
    const ratio = Math.max(0.01, props.ratio);
    const width = 104 * Math.min(1, ratio),
        height = 104 * Math.min(1, 1 / ratio);
    node?.position({ x: (128 - width) / 2, y: (128 - height) / 2 });
    node?.render(
        { src: props.src, isCrossOrigin: props.crossOrigin, appearance: props.appearance },
        width,
        height,
    );
}
onMounted(() => {
    if (!host.value) return;
    stage = new Konva.Stage({ container: host.value, width: 128, height: 128, listening: false });
    const layer = new Konva.Layer({ listening: false });
    node = new ImageNode({ src: props.src, isCrossOrigin: props.crossOrigin }, () => {}, 192);
    layer.add(node);
    stage.add(layer);
    render();
});
watch(() => [props.src, props.crossOrigin, props.appearance, props.ratio], render);
onBeforeUnmount(() => stage?.destroy());
</script>
<template>
    <div
        class="flex aspect-square items-center justify-center overflow-hidden rounded bg-muted/40"
        aria-hidden="true"
    >
        <div ref="host" class="pointer-events-none size-32 shrink-0" />
    </div>
</template>
