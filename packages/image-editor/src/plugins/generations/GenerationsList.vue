<script setup lang="ts">
import { useInfiniteQuery } from '@tanstack/vue-query';
import { computed } from 'vue';
import { Button } from '../../components/ui/button';
import type { Generation, GenerationImage, GenerationsAdapter } from './adapter';
import { flattenGenerationPages, generationsPageQuery } from './queries';
import { isInsertable } from './state';

// Готовые генерации пользователя: постраничный список с догрузкой. Выбранное
// изображение вставляется на холст.
const props = defineProps<{
    adapter: GenerationsAdapter;
    actionLabel?: string;
    onInsert: (generation: Generation, image: GenerationImage) => void;
}>();

const query = useInfiniteQuery(generationsPageQuery(props.adapter));

const generations = computed(() => flattenGenerationPages(query.data.value?.pages ?? []));
</script>

<template>
    <div class="flex flex-col gap-3 p-3">
        <p v-if="query.isPending.value" class="text-xs text-muted-foreground">
            Загружаем генерации…
        </p>

        <p v-else-if="query.isError.value" class="text-xs text-destructive">
            Генерации не загрузились. Попробуйте ещё раз.
        </p>

        <p v-else-if="generations.length === 0" class="text-xs text-muted-foreground">
            Готовых генераций пока нет. Создайте первую на соседней вкладке.
        </p>

        <div v-else class="grid grid-cols-2 gap-2">
            <template v-for="generation in generations" :key="generation.id">
                <button
                    v-for="(image, index) in generation.images"
                    :key="`${generation.id}-${index}`"
                    type="button"
                    class="overflow-hidden rounded-md border border-border transition-colors hover:border-primary"
                    :title="generation.prompt"
                    :aria-label="`${actionLabel ?? 'Вставить изображение генерации'} «${generation.prompt}»`"
                    :disabled="!isInsertable(generation)"
                    @click="props.onInsert(generation, image)"
                >
                    <img
                        :src="image.url"
                        :alt="generation.prompt"
                        loading="lazy"
                        class="aspect-square w-full object-cover"
                    />
                </button>
            </template>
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
    </div>
</template>
