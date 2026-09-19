<script setup lang="ts">
import { useInfiniteQuery } from '@tanstack/vue-query';
import { ImagePlus, Trash2 } from '@lucide/vue';
import { computed, ref } from 'vue';
import {
    AlertDialog,
    AlertDialogAction,
    AlertDialogCancel,
    AlertDialogContent,
    AlertDialogDescription,
    AlertDialogFooter,
    AlertDialogHeader,
    AlertDialogTitle,
} from '../../components/ui/alert-dialog';
import { Button } from '../../components/ui/button';
import type { ImageFileRules } from './files';
import type { GalleryAdapter, GalleryImage } from './gallery-adapter';
import { flattenGalleryPages, galleryPageQuery, galleryUsage } from './gallery-queries';

// Галерея пользователя: сетка превью с загрузкой файла, догрузкой следующих
// страниц и удалением через подтверждение. Сеть панель не знает — все
// обращения идут через адаптер.
const props = defineProps<{
    adapter: GalleryAdapter;
    rules: ImageFileRules;
    onFiles: (files: readonly File[]) => Promise<void>;
    onInsert: (image: GalleryImage) => void;
    onDelete: (image: GalleryImage) => Promise<void>;
}>();

const input = ref<HTMLInputElement | null>(null);
const isUploading = ref(false);

// Открытость диалога и выбранная картинка живут порознь: закрытие диалога
// приходит раньше нажатия на его кнопку, и общее состояние обнуляло бы выбор
// до того, как удаление о нём узнает.
const isConfirmOpen = ref(false);
const pendingDeletion = ref<GalleryImage | null>(null);

const query = useInfiniteQuery(galleryPageQuery(props.adapter));

const images = computed(() => flattenGalleryPages(query.data.value?.pages ?? []));
const usage = computed(() => galleryUsage(query.data.value?.pages ?? []));

function pick(): void {
    input.value?.click();
}

async function onChange(event: Event): Promise<void> {
    const target = event.target as HTMLInputElement;
    const files = [...(target.files ?? [])];

    target.value = '';

    if (files.length === 0) {
        return;
    }

    isUploading.value = true;

    try {
        await props.onFiles(files);
    } finally {
        isUploading.value = false;
    }
}

function askDeletion(image: GalleryImage): void {
    pendingDeletion.value = image;
    isConfirmOpen.value = true;
}

async function confirmDeletion(): Promise<void> {
    const image = pendingDeletion.value;

    isConfirmOpen.value = false;

    if (image !== null) {
        await props.onDelete(image);
    }

    pendingDeletion.value = null;
}
</script>

<template>
    <div class="flex flex-col gap-3 p-3">
        <div class="flex items-center justify-between gap-2">
            <Button size="sm" :disabled="isUploading" @click="pick">
                <ImagePlus />
                {{ isUploading ? 'Загружаем…' : 'Загрузить файл' }}
            </Button>

            <span class="text-xs text-muted-foreground">
                {{ usage.usedCount }} из {{ usage.limit }}
            </span>
        </div>

        <p class="text-xs text-muted-foreground">
            Нажмите на картинку, чтобы добавить её на холст.
        </p>
        <p v-if="query.isPending.value" class="text-xs text-muted-foreground">Загружаем галерею…</p>

        <p v-else-if="query.isError.value" class="text-xs text-destructive">
            Галерея не загрузилась. Попробуйте ещё раз.
        </p>

        <p v-else-if="images.length === 0" class="text-xs text-muted-foreground">
            В галерее пока пусто. Загрузите первую картинку — она останется здесь и после
            перезахода.
        </p>

        <div v-else class="grid grid-cols-2 gap-2">
            <div
                v-for="image in images"
                :key="image.id"
                class="group relative overflow-hidden rounded-md border border-border transition-colors hover:border-primary"
            >
                <button
                    type="button"
                    class="block w-full"
                    :title="image.fileName"
                    :aria-label="`Вставить картинку «${image.fileName}» на холст`"
                    @click="props.onInsert(image)"
                >
                    <img
                        :src="image.previewUrl"
                        :alt="image.fileName"
                        loading="lazy"
                        class="aspect-square w-full object-cover"
                    />
                </button>

                <button
                    type="button"
                    class="absolute right-1 top-1 rounded-md bg-background/80 p-1 text-muted-foreground opacity-0 transition-opacity hover:text-destructive focus-visible:opacity-100 group-hover:opacity-100"
                    :aria-label="`Удалить картинку «${image.fileName}» из галереи`"
                    @click="askDeletion(image)"
                >
                    <Trash2 class="size-4" />
                </button>
            </div>
        </div>

        <Button
            v-if="query.hasNextPage.value"
            size="sm"
            variant="outline"
            :disabled="query.isFetchingNextPage.value"
            @click="query.fetchNextPage()"
        >
            {{ query.isFetchingNextPage.value ? 'Загружаем…' : 'Показать ещё' }}
        </Button>

        <p class="text-xs leading-relaxed text-muted-foreground">
            Файл можно и перетащить прямо на холст — он попадёт в галерею и встанет в точку под
            указателем.
        </p>

        <input
            ref="input"
            type="file"
            class="sr-only"
            :accept="props.rules.acceptedTypes.join(',')"
            multiple
            aria-label="Картинка с устройства"
            @change="onChange"
        />

        <AlertDialog :open="isConfirmOpen" @update:open="(open: boolean) => (isConfirmOpen = open)">
            <AlertDialogContent>
                <AlertDialogHeader>
                    <AlertDialogTitle>Удалить картинку из галереи?</AlertDialogTitle>
                    <AlertDialogDescription>
                        Картинка «{{ pendingDeletion?.fileName }}» удалится вместе с файлом. Уже
                        стоящая на холсте копия останется, но после перезагрузки страницы она больше
                        не откроется.
                    </AlertDialogDescription>
                </AlertDialogHeader>
                <AlertDialogFooter>
                    <AlertDialogCancel>Отмена</AlertDialogCancel>
                    <AlertDialogAction @click="confirmDeletion">Удалить</AlertDialogAction>
                </AlertDialogFooter>
            </AlertDialogContent>
        </AlertDialog>
    </div>
</template>
