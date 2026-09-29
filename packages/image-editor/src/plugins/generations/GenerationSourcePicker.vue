<script setup lang="ts">
import { computed, ref } from 'vue';
import { useInfiniteQuery } from '@tanstack/vue-query';
import type { GalleryAdapter } from '../image/gallery-adapter';
import { galleryPageQuery, flattenGalleryPages } from '../image/gallery-queries';
import type { GenerationsAdapter, GenerationSourceImage } from './adapter';
import GenerationsList from './GenerationsList.vue';
import { Button } from '../../components/ui/button';

const props = defineProps<{ galleryAdapter: GalleryAdapter; adapter: GenerationsAdapter }>();
const emit = defineEmits<{ select: [source: GenerationSourceImage] }>();
const tab = ref<'files' | 'generations'>('files');
const gallery = useInfiniteQuery(galleryPageQuery(props.galleryAdapter));
const images = computed(() => flattenGalleryPages(gallery.data.value?.pages ?? []));
</script>
<template>
    <div class="space-y-2">
        <p class="px-3 pt-3 text-sm">Выберите исходное изображение</p>
        <div class="flex gap-2 px-3" role="group" aria-label="Источник изображения">
            <Button
                size="sm"
                :variant="tab === 'files' ? 'secondary' : 'ghost'"
                @click="tab = 'files'"
                >Файлы</Button
            >
            <Button
                size="sm"
                :variant="tab === 'generations' ? 'secondary' : 'ghost'"
                @click="tab = 'generations'"
                >Генерации</Button
            >
        </div>
        <GenerationsList
            v-if="tab === 'generations'"
            :adapter="adapter"
            action-label="Выбрать исходное изображение"
            :on-insert="
                (generation, image) => emit('select', { ...image, name: generation.prompt })
            "
        />
        <div v-else class="space-y-2 p-3">
            <p v-if="gallery.isPending.value" class="text-xs text-muted-foreground">
                Загружаем файлы…
            </p>
            <p v-else-if="gallery.isError.value" class="text-xs text-destructive">
                Не удалось загрузить файлы.
                <button class="underline" @click="gallery.refetch()">Повторить</button>
            </p>
            <p v-else-if="!images.length" class="text-xs text-muted-foreground">
                Файлов пока нет. Добавьте изображение во вкладке «Файл».
            </p>
            <div class="grid grid-cols-2 gap-2">
                <button
                    v-for="image in images"
                    :key="image.id"
                    class="overflow-hidden rounded-md border border-border hover:border-primary"
                    :aria-label="`Выбрать файл ${image.fileName}`"
                    @click="
                        emit('select', {
                            url: image.url,
                            width: image.width,
                            height: image.height,
                            name: image.fileName,
                        })
                    "
                >
                    <img
                        :src="image.previewUrl"
                        :alt="image.fileName"
                        loading="lazy"
                        class="aspect-square w-full object-cover"
                    />
                </button>
            </div>
            <Button
                v-if="gallery.hasNextPage.value"
                variant="outline"
                size="sm"
                :disabled="gallery.isFetchingNextPage.value"
                @click="gallery.fetchNextPage()"
                >Показать ещё</Button
            >
        </div>
    </div>
</template>
