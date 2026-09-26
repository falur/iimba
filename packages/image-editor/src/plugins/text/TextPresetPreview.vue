<script setup lang="ts">
import Konva from 'konva';
import { onBeforeUnmount, onMounted, ref } from 'vue';
import { createTextPresetObjects, type TextPreset } from './presets';
import { DEFAULT_TEXT_DATA } from './text-data';
import { TextNode } from './text-node';
import { useEditorSession } from '../../composables/use-editor-session';

const props = defineProps<{ preset: TextPreset; background?: string }>();
const host = ref<HTMLDivElement | null>(null);
const session = useEditorSession();
let stage: Konva.Stage | null = null;
let observer: ResizeObserver | null = null;

onMounted(() => {
    if (host.value === null) return;
    stage = new Konva.Stage({ container: host.value, width: 128, height: 128, listening: false });
    const layer = new Konva.Layer({ listening: false });
    const composition = new Konva.Group({
        offsetX: 200,
        offsetY: (1000 - props.preset.height) / 2,
        listening: false,
    });
    for (const object of createTextPresetObjects(
        props.preset,
        { width: 1000, height: 1000, background: '#ffffff' },
        DEFAULT_TEXT_DATA,
    )) {
        const node = new TextNode(object.data, session.notify);
        node.position({ x: object.x, y: object.y });
        node.render(object.data, object.width);
        composition.add(node);
    }
    layer.add(composition);
    stage.add(layer);
    const fit = () => {
        const size = Math.max(1, host.value?.clientWidth ?? 128);
        const scale = Math.max(1, size - 20) / 600;
        stage?.size({ width: size, height: size });
        composition.scale({ x: scale, y: scale });
        composition.position({ x: 10, y: (size - props.preset.height * scale) / 2 });
        layer.batchDraw();
    };
    observer = new ResizeObserver(fit);
    observer.observe(host.value);
    fit();
});
onBeforeUnmount(() => {
    observer?.disconnect();
    stage?.destroy();
});
</script>

<template>
    <div
        ref="host"
        class="pointer-events-none aspect-square w-full"
        :style="{ background: props.background ?? '#ffffff' }"
        aria-hidden="true"
    />
</template>
