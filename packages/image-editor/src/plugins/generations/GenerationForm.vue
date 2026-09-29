<script setup lang="ts">
import { useMutation, useQuery, useQueryClient } from '@tanstack/vue-query';
import { Sparkles, ChevronDown, Check, LoaderCircle, Plus } from '@lucide/vue';
import { computed, ref, watch, useId } from 'vue';
import { onClickOutside } from '@vueuse/core';
import { Button } from '../../components/ui/button';
import type {
    Generation,
    GenerationEstimateRequest,
    GenerationImage,
    GenerationModel,
    GenerationStartResult,
    GenerationSourceImage,
    GenerationsAdapter,
} from './adapter';
import { estimateQuery, generationStatusQuery, generationsQueryKey, modelsQuery } from './queries';
import { generationFormIssue, isInsertable, runStateOf } from './state';

// Форма новой генерации: модель, промпт, параметры и примерная цена, которая
// пересчитывается при изменении влияющего значения. Отказ показывается
// причиной с её мерой и оставляет форму заполненной.
const props = defineProps<{
    adapter: GenerationsAdapter;
    pollIntervalMs: number;
    source?: GenerationSourceImage;
    previousStart?: GenerationStartResult;
    onTopUp?: () => void;
    onInsert: (
        generation: Generation,
        image: GenerationImage,
        source?: GenerationSourceImage,
    ) => void;
}>();

const emit = defineEmits<{
    'clear-source': [];
    started: [result: GenerationStartResult, source: GenerationSourceImage];
}>();
const sourcePixels = ref(0);
const sourceFailed = ref(false);
const startedSource = ref<GenerationSourceImage | undefined>(
    props.previousStart ? props.source : undefined,
);
const queryClient = useQueryClient();

const models = useQuery(modelsQuery(props.adapter, props.source ? 'edit' : 'create'));

const modelId = ref<number | null>(null);
const modelMenuOpen = ref(false);
const modelMenu = ref<HTMLElement | null>(null);
const modelTrigger = ref<HTMLButtonElement | null>(null);
const modelMenuId = useId();
onClickOutside(modelMenu, () => {
    modelMenuOpen.value = false;
});

function closeModelMenu(): void {
    modelMenuOpen.value = false;
    modelTrigger.value?.focus();
}

const prompt = ref('');
const imagesCount = ref(1);
const parameterValues = ref<Record<string, string>>({});
const startResult = ref<GenerationStartResult | null>(props.previousStart ?? null);

const selectedModel = computed<GenerationModel | null>(
    () => models.data.value?.find((model) => model.id === modelId.value) ?? null,
);

// Первая доступная модель выбирается сама: форма не должна открываться пустой.
watch(
    () => models.data.value,
    (list) => {
        if (modelId.value === null && list !== undefined && list.length > 0) {
            selectModel(list[0] as GenerationModel);
        }
    },
    { immediate: true },
);

function selectModel(model: GenerationModel): void {
    modelId.value = model.id;
    imagesCount.value = 1;
    parameterValues.value = Object.fromEntries(
        model.parameters.map((parameter) => [parameter.name, parameter.values[0] ?? '']),
    );
}

const estimateRequest = computed<GenerationEstimateRequest | null>(() => {
    const model = selectedModel.value;

    if (model === null) {
        return null;
    }

    return {
        imageModelId: model.id,
        inputPixels: props.source ? sourcePixels.value : 0,
        prompt: prompt.value,
        imagesCount: imagesCount.value,
        parameters: model.parameters.map((parameter) => ({
            name: parameter.name,
            value: parameterValues.value[parameter.name] ?? parameter.values[0] ?? '',
        })),
    };
});

const estimate = useQuery(
    computed(() => ({
        ...estimateQuery(props.adapter, estimateRequest.value ?? emptyRequest()),
        enabled: estimateRequest.value !== null,
    })),
);

const formIssue = computed(() => {
    if (models.isPending.value) return 'Загружаем модели…';
    if (models.isError.value) return 'Не удалось загрузить модели';
    return generationFormIssue(
        selectedModel.value,
        prompt.value,
        imagesCount.value,
        estimateRequest.value?.parameters ?? [],
        !props.source
            ? 'none'
            : sourceFailed.value
              ? 'failed'
              : sourcePixels.value === 0
                ? 'loading'
                : 'ready',
    );
});

const start = useMutation({
    mutationFn: async (): Promise<GenerationStartResult> => {
        const request = estimateRequest.value;

        if (request === null) {
            throw new Error('Модель не выбрана.');
        }
        if (formIssue.value) throw new Error(formIssue.value);

        const source = props.source;
        const result = await props.adapter.startGeneration({ ...request, sourceImage: source });
        if (result.isStarted) {
            startedSource.value = source;
            if (source) emit('started', result, source);
        }
        return result;
    },
    onSuccess: (result) => {
        startResult.value = result;

        if (result.isStarted) {
            prompt.value = '';
        }
    },
});

const startedId = computed(() =>
    startResult.value?.isStarted === true ? startResult.value.generationId : null,
);

const status = useQuery(
    computed(() => ({
        ...generationStatusQuery(props.adapter, startedId.value ?? 0, props.pollIntervalMs),
        enabled: startedId.value !== null,
    })),
);

const runState = computed(() => runStateOf(startResult.value, status.data.value ?? null));
const needsTopUp = computed(
    () =>
        !start.isPending.value &&
        !start.isError.value &&
        runState.value === 'refused' &&
        startResult.value?.refusalReason === 'insufficient_funds',
);

// Готовая генерация пополняет список «Мои»: иначе она появилась бы там
// только после перезагрузки.
watch(
    () => status.data.value?.status,
    (value) => {
        if (value === 'succeeded') {
            void queryClient.invalidateQueries({ queryKey: generationsQueryKey() });
        }
    },
);

function emptyRequest(): GenerationEstimateRequest {
    return { imageModelId: 0, prompt: '', parameters: [], imagesCount: 1 };
}

function formatPrice(kopecks: number): string {
    return `${(kopecks / 100).toFixed(2).replace('.', ',')} ₽`;
}
</script>

<template>
    <div class="flex flex-col gap-3 p-3">
        <div v-if="source" class="space-y-2">
            <div class="flex items-center justify-between gap-2">
                <span class="text-xs text-muted-foreground">Исходное изображение</span
                ><button
                    class="text-xs text-primary"
                    :disabled="start.isPending.value"
                    @click="emit('clear-source')"
                >
                    Выбрать другое
                </button>
            </div>
            <img
                :src="source.url"
                :alt="source.name"
                class="max-h-40 w-full rounded-md bg-background object-contain"
                @load="
                    sourcePixels =
                        ($event.target as HTMLImageElement).naturalWidth *
                        ($event.target as HTMLImageElement).naturalHeight;
                    sourceFailed = false;
                "
                @error="sourceFailed = true"
            />
            <p v-if="sourceFailed" class="text-xs text-destructive">
                Исходное изображение не загрузилось. Выберите другое.
            </p>
            <p v-if="source.layerId" class="text-xs text-muted-foreground">
                Выбранный результат заменит картинку в исходном слое. Положение и размер сохранятся.
            </p>
        </div>
        <p v-if="models.isPending.value" class="text-xs text-muted-foreground">Загружаем модели…</p>
        <p v-else-if="models.isError.value" class="text-xs text-destructive">
            Модели не загрузились. Попробуйте ещё раз.
        </p>

        <div class="contents">
            <div
                ref="modelMenu"
                class="flex flex-col gap-2"
                @keydown.esc.stop.prevent="closeModelMenu"
            >
                <span :id="`${modelMenuId}-label`" class="text-xs text-muted-foreground"
                    >Модель</span
                >
                <button
                    ref="modelTrigger"
                    type="button"
                    class="flex w-full items-center gap-2 rounded-xl border border-border bg-background p-3 text-left text-sm hover:border-primary focus-visible:outline-2 focus-visible:outline-ring"
                    :aria-expanded="modelMenuOpen"
                    :aria-controls="modelMenuId"
                    :aria-labelledby="`${modelMenuId}-label ${modelMenuId}-current`"
                    @click="modelMenuOpen = !modelMenuOpen"
                >
                    <Sparkles class="size-5 shrink-0 text-primary" aria-hidden="true" />
                    <span
                        :id="`${modelMenuId}-current`"
                        class="min-w-0 flex-1 break-words font-medium"
                        >{{ selectedModel?.name ?? 'Выберите модель' }}</span
                    >
                    <ChevronDown
                        class="size-4 shrink-0 transition-transform"
                        :class="{ 'rotate-180': modelMenuOpen }"
                        aria-hidden="true"
                    />
                </button>
                <div
                    v-if="modelMenuOpen"
                    :id="modelMenuId"
                    class="flex max-h-72 flex-col gap-1 overflow-y-auto overscroll-contain rounded-xl border border-border p-2"
                    role="group"
                    aria-label="Доступные модели"
                >
                    <button
                        v-for="model in models.data.value ?? []"
                        :key="model.id"
                        type="button"
                        :aria-pressed="model.id === modelId"
                        class="w-full rounded-lg p-3 text-left focus-visible:outline-2 focus-visible:outline-ring"
                        :class="model.id === modelId ? 'bg-accent' : 'hover:bg-accent/60'"
                        @click="
                            selectModel(model);
                            closeModelMenu();
                        "
                    >
                        <span class="flex items-center justify-between gap-2 text-sm font-semibold">
                            {{ model.name }}
                            <Check
                                v-if="model.id === modelId"
                                class="size-4 shrink-0 text-primary"
                                aria-hidden="true"
                            />
                        </span>
                        <span
                            v-if="model.description"
                            class="mt-1 block text-xs leading-relaxed text-muted-foreground"
                            >{{ model.description }}</span
                        >
                        <span class="mt-2 block text-xs font-medium text-primary"
                            >примерно {{ formatPrice(model.estimatedPrice) }} за генерацию</span
                        >
                    </button>
                </div>
                <p
                    v-if="selectedModel?.description"
                    class="text-xs leading-relaxed text-muted-foreground"
                >
                    {{ selectedModel.description }}
                </p>
            </div>

            <label class="flex flex-col gap-1 text-xs text-muted-foreground">
                Промпт
                <textarea
                    v-model="prompt"
                    rows="3"
                    class="rounded-md border border-border bg-background px-2 py-1.5 text-sm text-foreground"
                    :placeholder="
                        source ? 'Опишите, что изменить в изображении' : 'Опишите, что нарисовать'
                    "
                ></textarea>
            </label>

            <label
                v-for="parameter in selectedModel?.parameters ?? []"
                :key="parameter.name"
                class="flex flex-col gap-1 text-xs text-muted-foreground"
            >
                {{ parameter.label }}
                <select
                    class="rounded-md border border-border bg-background px-2 py-1.5 text-sm text-foreground"
                    :value="parameterValues[parameter.name]"
                    @change="
                        parameterValues[parameter.name] = ($event.target as HTMLSelectElement).value
                    "
                >
                    <option v-for="value in parameter.values" :key="value" :value="value">
                        {{ value }}
                    </option>
                </select>
            </label>

            <label
                v-if="(selectedModel?.maxImages ?? 1) > 1"
                class="flex flex-col gap-1 text-xs text-muted-foreground"
            >
                Количество изображений
                <input
                    v-model.number="imagesCount"
                    type="number"
                    min="1"
                    :max="selectedModel?.maxImages ?? 1"
                    class="rounded-md border border-border bg-background px-2 py-1.5 text-sm text-foreground"
                />
            </label>

            <p class="text-xs text-muted-foreground">
                <template v-if="estimate.data.value?.estimatedPrice != null">
                    Примерная цена: {{ formatPrice(estimate.data.value.estimatedPrice) }}
                    <template v-if="estimate.data.value.resultSize !== null">
                        · {{ estimate.data.value.resultSize.width }} ×
                        {{ estimate.data.value.resultSize.height }}
                    </template>
                </template>
                <template v-else>Примерная цена считается…</template>
            </p>

            <Button
                class="h-auto min-h-11 whitespace-normal px-3 py-2 text-center disabled:opacity-100"
                :class="
                    formIssue && !start.isPending.value
                        ? 'border border-red-500 bg-red-50 text-red-700 dark:bg-red-950 dark:text-red-200'
                        : ''
                "
                :disabled="!!formIssue || start.isPending.value"
                :aria-busy="start.isPending.value"
                @click="start.mutate()"
            >
                <LoaderCircle v-if="start.isPending.value" class="animate-spin" />
                <Sparkles v-else-if="!formIssue" />
                {{
                    start.isPending.value
                        ? source
                            ? 'Загружаем изображение и запускаем…'
                            : 'Запускаем генерацию…'
                        : (formIssue ?? (source ? 'Изменить' : 'Создать'))
                }}
            </Button>

            <p v-if="start.isError.value" class="text-xs text-destructive" role="status">
                {{ start.error.value?.message ?? 'Генерация не запущена.' }}
            </p>

            <p v-else-if="runState === 'refused'" class="text-xs text-destructive" role="status">
                {{ startResult?.refusalMessage ?? 'Генерация не запущена.' }}
            </p>
            <Button v-if="needsTopUp && onTopUp" class="w-full" @click="onTopUp()">
                <Plus /> Пополнить баланс
            </Button>

            <div
                v-if="runState !== 'idle' && runState !== 'refused' && !start.isError.value"
                class="flex flex-col gap-2 rounded-md border border-border p-2"
            >
                <p class="text-xs text-muted-foreground" role="status">
                    {{ status.data.value?.statusLabel ?? 'В очереди' }}
                </p>

                <p v-if="status.isError.value" class="text-xs text-destructive">
                    Состояние генерации не получено. Она продолжает выполняться — откройте раздел
                    изображений.
                </p>

                <p
                    v-else-if="status.data.value?.failureMessage != null"
                    class="text-xs text-destructive"
                >
                    {{ status.data.value.failureMessage }}
                </p>

                <div
                    v-if="status.data.value != null && isInsertable(status.data.value)"
                    class="grid grid-cols-2 gap-2"
                >
                    <button
                        v-for="(image, index) in status.data.value.images"
                        :key="index"
                        type="button"
                        class="overflow-hidden rounded-md border border-border hover:border-primary"
                        :aria-label="
                            startedSource?.layerId
                                ? `Заменить слой результатом ${index + 1}`
                                : `Вставить изображение ${index + 1} на холст`
                        "
                        @click="
                            props.onInsert(status.data.value as Generation, image, startedSource)
                        "
                    >
                        <img
                            :src="image.url"
                            alt="Результат генерации"
                            class="aspect-square w-full object-cover"
                        />
                    </button>
                </div>
            </div>
        </div>
    </div>
</template>
