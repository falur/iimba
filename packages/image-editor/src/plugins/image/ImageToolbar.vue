<script setup lang="ts">
import { Maximize2, Minimize2, RefreshCcw } from '@lucide/vue';
import { computed, ref } from 'vue';
import { Button } from '../../components/ui/button';
import { useEditorSession } from '../../composables/use-editor-session';
import { updateObject } from '../../core/commands';
import { findObject } from '../../core/document';
import type { ImageFileRules } from './files';
import { checkImageFile } from './files';
import { fitImageToCanvas } from './fitting';
import type { ImageFitMode } from './fitting';
import type { ImageObjectData } from './image-object';
import { measureImage, readFileAsDataUrl } from './image-object';

// Контролы тулбара для выделенного изображения: замена файла и вписывание
// в холст по стороне или заполнением.
const props = defineProps<{ rules: ImageFileRules }>();

const session = useEditorSession();
const input = ref<HTMLInputElement | null>(null);

const selected = computed(() => {
    const id = session.stores.selection.singleSelectedId;

    return id === null ? null : findObject(session.stores.document.document, id);
});

async function fit(mode: ImageFitMode): Promise<void> {
    const object = selected.value;

    if (object === null) {
        return;
    }

    const data = object.data as ImageObjectData;

    try {
        const size = await measureImage(data.src, data.isCrossOrigin);
        const bounds = fitImageToCanvas(size, session.stores.document.document.canvas, mode);

        session.stores.document.apply((document) => updateObject(document, object.id, bounds));
    } catch {
        session.notify('Размер изображения не прочитан: вписать его в холст не удалось.');
    }
}

async function replace(event: Event): Promise<void> {
    const target = event.target as HTMLInputElement;
    const file = target.files?.[0];
    const object = selected.value;

    target.value = '';

    if (file === undefined || object === null) {
        return;
    }

    const check = checkImageFile(file, props.rules);

    if (!check.isAccepted) {
        session.notify(check.reason);

        return;
    }

    try {
        const src = await readFileAsDataUrl(file);

        session.stores.document.apply((document) =>
            updateObject<ImageObjectData>(document, object.id, {
                data: { src, isCrossOrigin: false },
                name: file.name,
            }),
        );
    } catch {
        session.notify(`Файл «${file.name}» прочитать не удалось.`);
    }
}
</script>

<template>
    <div class="flex items-center gap-1 whitespace-nowrap">
        <span class="mr-1 text-sm text-muted-foreground">Изображение</span>

        <Button variant="ghost" size="sm" title="Заменить файл" @click="input?.click()">
            <RefreshCcw />
            Заменить
        </Button>
        <Button variant="ghost" size="sm" title="Вписать в холст целиком" @click="fit('contain')">
            <Minimize2 />
            Вписать
        </Button>
        <Button variant="ghost" size="sm" title="Заполнить холст" @click="fit('cover')">
            <Maximize2 />
            Заполнить
        </Button>

        <input
            ref="input"
            type="file"
            class="sr-only"
            :accept="props.rules.acceptedTypes.join(',')"
            aria-label="Заменить изображение"
            @change="replace"
        />
    </div>
</template>
