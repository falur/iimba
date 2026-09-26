<script setup lang="ts">
import { useInfiniteQuery } from '@tanstack/vue-query';
import { ExternalLink, LoaderCircle, Search, X } from '@lucide/vue';
import { useDebounceFn } from '@vueuse/core';
import { computed, ref, watch } from 'vue';
import { Button } from '../../components/ui/button';
import type { StockAdapter, StockImage, StockImageOrder } from './adapter';
import { STOCK_IMAGE_ORDERS, STOCK_IMAGE_TYPES } from './adapter';
import { flattenStockPages, stockPageQuery, stockRefusal } from './queries';
import type { StockState } from './state';
import { STOCK_ORDER_LABELS, STOCK_TYPE_LABELS, isSearchPending } from './state';

// Вкладка стокового источника: три подвкладки со своим поиском, плитка
// выдачи кладкой и добавление картинки на холст. Сеть панель не знает —
// все обращения идут через адаптер.
const props = defineProps<{
    adapter: StockAdapter;
    state: StockState;
    sourceName: string;
    sourceUrl: string;
    onInsert: (image: StockImage) => Promise<void>;
}>();

/**
 * Сколько ждать после последней правки строки поиска, миллисекунды. Секунда
 * выбрана по самому источнику: он отвечает от полусекунды до нескольких
 * секунд, и запрос на каждую букву превращал бы набор слова в очередь
 * обгоняющих друг друга обращений.
 */
const SEARCH_DEBOUNCE_MS = 1000;

const activeType = props.state.activeType;
const order = props.state.order;

/** Что набрано в поле прямо сейчас. */
const search = ref(props.state.queryOf(activeType.value));

/** Что ищется: поле догоняет его с задержкой либо сразу по Enter. */
const submittedSearch = ref(search.value);

const submitLater = useDebounceFn((value: string) => {
    submittedSearch.value = value;
}, SEARCH_DEBOUNCE_MS);

watch(search, (value) => {
    props.state.setQuery(activeType.value, value);
    void submitLater(value);
});

watch(activeType, (type) => {
    // Смена подвкладки — не набор слова: её запрос ищется сразу.
    search.value = props.state.queryOf(type);
    submittedSearch.value = search.value;
});

const query = useInfiniteQuery(
    computed(() =>
        stockPageQuery(props.adapter, activeType.value, submittedSearch.value, order.value),
    ),
);

/**
 * Идёт ли поиск прямо сейчас. Ожидание набора считается поиском тоже: иначе
 * между последней буквой и уходом запроса панель выглядела бы застывшей.
 */
const isSearching = computed(() =>
    isSearchPending(search.value, submittedSearch.value, query.isFetching.value),
);

const images = computed(() => flattenStockPages(query.data.value?.pages ?? []));
const refusal = computed(() => stockRefusal(query.data.value?.pages ?? []));

const importingId = ref<number | null>(null);

function selectType(type: (typeof STOCK_IMAGE_TYPES)[number]): void {
    activeType.value = type;
}

function selectOrder(value: StockImageOrder): void {
    order.value = value;
}

/**
 * Искать набранное немедленно: Enter на клавиатуре и кнопка «Поиск»
 * на экранной клавиатуре телефона не должны ждать окончания задержки.
 */
function submitNow(): void {
    submittedSearch.value = search.value;
}

function clearSearch(): void {
    search.value = '';
    submittedSearch.value = '';
}

/** Пропорции превью: плитка держит их до того, как картинка загрузится. */
function tileRatio(image: StockImage): string | undefined {
    return image.previewWidth > 0 && image.previewHeight > 0
        ? `${image.previewWidth} / ${image.previewHeight}`
        : undefined;
}

async function add(image: StockImage): Promise<void> {
    if (importingId.value !== null) {
        return;
    }

    importingId.value = image.id;

    try {
        await props.onInsert(image);
    } finally {
        importingId.value = null;
    }
}
</script>

<template>
    <div class="flex flex-col gap-3 p-3">
        <div class="flex gap-1 rounded-md bg-muted p-1" role="tablist">
            <button
                v-for="type in STOCK_IMAGE_TYPES"
                :key="type"
                type="button"
                role="tab"
                :aria-selected="activeType === type"
                class="flex-1 rounded-sm px-2 py-1 text-xs transition-colors"
                :class="
                    activeType === type
                        ? 'bg-background text-foreground shadow-sm'
                        : 'text-muted-foreground hover:text-foreground'
                "
                @click="selectType(type)"
            >
                {{ STOCK_TYPE_LABELS[type] }}
            </button>
        </div>

        <div class="flex items-center gap-1 text-xs text-muted-foreground" role="radiogroup">
            <span>Показывать:</span>

            <button
                v-for="value in STOCK_IMAGE_ORDERS"
                :key="value"
                type="button"
                role="radio"
                :aria-checked="order === value"
                class="rounded-sm px-1.5 py-0.5 transition-colors"
                :class="
                    order === value
                        ? 'bg-muted text-foreground'
                        : 'text-muted-foreground hover:text-foreground'
                "
                @click="selectOrder(value)"
            >
                {{ STOCK_ORDER_LABELS[value] }}
            </button>
        </div>

        <div class="relative">
            <Search
                class="pointer-events-none absolute left-2 top-1/2 size-4 -translate-y-1/2 text-muted-foreground"
            />
            <input
                v-model="search"
                type="search"
                inputmode="search"
                enterkeyhint="search"
                autocomplete="off"
                autocapitalize="off"
                autocorrect="off"
                spellcheck="false"
                :placeholder="`Поиск в ${props.sourceName}`"
                :aria-label="`Поиск картинок в ${props.sourceName}`"
                class="w-full rounded-md border border-border bg-background py-1.5 pl-8 pr-8 text-sm text-foreground"
                @keyup.enter="submitNow"
                @change="submitNow"
            />

            <LoaderCircle
                v-if="isSearching"
                class="absolute right-2 top-1/2 size-4 -translate-y-1/2 animate-spin text-muted-foreground"
                role="status"
                aria-label="Идёт поиск"
            />
            <button
                v-else-if="search !== ''"
                type="button"
                class="absolute right-2 top-1/2 -translate-y-1/2 text-muted-foreground hover:text-foreground"
                aria-label="Очистить строку поиска"
                @click="clearSearch"
            >
                <X class="size-4" />
            </button>
        </div>

        <p
            v-if="isSearching"
            class="flex items-center gap-2 text-xs text-muted-foreground"
            role="status"
        >
            <LoaderCircle class="size-3.5 animate-spin" />
            Ищем картинки…
        </p>

        <p v-else-if="query.isError.value" class="text-xs text-destructive">
            Выдача не загрузилась. Попробуйте ещё раз.
        </p>

        <p v-if="refusal !== null" class="text-xs text-destructive" role="status">
            {{ refusal }}
        </p>

        <p v-else-if="!isSearching && images.length === 0" class="text-xs text-muted-foreground">
            По запросу ничего не нашлось. Попробуйте другие слова.
        </p>

        <div v-if="images.length > 0" class="columns-2 gap-2">
            <figure
                v-for="image in images"
                :key="image.id"
                class="group relative mb-2 break-inside-avoid overflow-hidden rounded-md border border-border transition-colors hover:border-primary"
            >
                <button
                    type="button"
                    class="block w-full disabled:opacity-60"
                    :disabled="importingId !== null"
                    :aria-label="`Добавить картинку автора ${image.authorName} на холст`"
                    @click="add(image)"
                >
                    <img
                        :src="image.previewUrl"
                        :alt="`Картинка автора ${image.authorName}`"
                        loading="lazy"
                        class="w-full object-cover"
                        :style="{ aspectRatio: tileRatio(image) }"
                    />
                </button>

                <figcaption
                    class="pointer-events-none absolute inset-x-0 bottom-0 flex items-center justify-between gap-1 bg-background/85 px-1.5 py-1 text-[11px] text-muted-foreground opacity-0 transition-opacity group-focus-within:opacity-100 group-hover:opacity-100"
                >
                    <span class="truncate">{{ image.authorName }}</span>

                    <a
                        :href="image.pageUrl"
                        target="_blank"
                        rel="noopener noreferrer"
                        class="pointer-events-auto text-muted-foreground hover:text-foreground"
                        :aria-label="`Открыть страницу картинки в ${props.sourceName}`"
                    >
                        <ExternalLink class="size-3.5" />
                    </a>
                </figcaption>

                <span
                    v-if="importingId === image.id"
                    class="absolute inset-0 flex items-center justify-center bg-background/70 text-xs text-foreground"
                    role="status"
                >
                    Добавляем…
                </span>
            </figure>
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
            Картинки берутся из
            <a
                :href="props.sourceUrl"
                target="_blank"
                rel="noopener noreferrer"
                class="underline underline-offset-2 hover:text-foreground"
            >
                {{ props.sourceName }}
            </a>
            и попадают в вашу галерею, откуда встают на холст.
        </p>
    </div>
</template>
