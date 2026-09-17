<script setup lang="ts">
import { useMutation, useQuery, useQueryClient } from '@tanstack/vue-query';
import { Sparkles } from '@lucide/vue';
import { computed, ref, watch } from 'vue';
import { Button } from '../../components/ui/button';
import type {
    Generation,
    GenerationEstimateRequest,
    GenerationImage,
    GenerationModel,
    GenerationStartResult,
    GenerationsAdapter,
} from './adapter';
import { estimateQuery, generationStatusQuery, generationsQueryKey, modelsQuery } from './queries';
import { isInsertable, runStateOf } from './state';

// Форма новой генерации: модель, промпт, параметры и примерная цена, которая
// пересчитывается при изменении влияющего значения. Отказ показывается
// причиной с её мерой и оставляет форму заполненной.
const props = defineProps<{
    adapter: GenerationsAdapter;
    pollIntervalMs: number;
    onInsert: (generation: Generation, image: GenerationImage) => void;
}>();

const queryClient = useQueryClient();

const models = useQuery(modelsQuery(props.adapter));

const modelId = ref<number | null>(null);
const prompt = ref('');
const imagesCount = ref(1);
const parameterValues = ref<Record<string, string>>({});
const startResult = ref<GenerationStartResult | null>(null);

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

const start = useMutation({
    mutationFn: async (): Promise<GenerationStartResult> => {
        const request = estimateRequest.value;

        if (request === null) {
            throw new Error('Модель не выбрана.');
        }

        return props.adapter.startGeneration(request);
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
        <p v-if="models.isPending.value" class="text-xs text-muted-foreground">Загружаем модели…</p>
        <p v-else-if="models.isError.value" class="text-xs text-destructive">
            Модели не загрузились. Попробуйте ещё раз.
        </p>

        <template v-else>
            <label class="flex flex-col gap-1 text-xs text-muted-foreground">
                Модель
                <select
                    class="rounded-md border border-border bg-background px-2 py-1.5 text-sm text-foreground"
                    :value="modelId ?? ''"
                    @change="
                        selectModel(
                            models.data.value?.find(
                                (model) =>
                                    model.id === Number(($event.target as HTMLSelectElement).value),
                            ) as GenerationModel,
                        )
                    "
                >
                    <option
                        v-for="model in models.data.value ?? []"
                        :key="model.id"
                        :value="model.id"
                    >
                        {{ model.name }}
                    </option>
                </select>
            </label>

            <label class="flex flex-col gap-1 text-xs text-muted-foreground">
                Промпт
                <textarea
                    v-model="prompt"
                    rows="3"
                    class="rounded-md border border-border bg-background px-2 py-1.5 text-sm text-foreground"
                    placeholder="Опишите, что нарисовать"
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
                size="sm"
                :disabled="prompt.trim() === '' || start.isPending.value"
                @click="start.mutate()"
            >
                <Sparkles />
                {{ start.isPending.value ? 'Запускаем…' : 'Создать' }}
            </Button>

            <p v-if="start.isError.value" class="text-xs text-destructive" role="status">
                {{ start.error.value?.message ?? 'Генерация не запущена.' }}
            </p>

            <p v-else-if="runState === 'refused'" class="text-xs text-destructive" role="status">
                {{ startResult?.refusalMessage ?? 'Генерация не запущена.' }}
            </p>

            <div
                v-else-if="runState !== 'idle' && !start.isError.value"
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
                        :aria-label="`Вставить изображение ${index + 1} на холст`"
                        @click="props.onInsert(status.data.value as Generation, image)"
                    >
                        <img
                            :src="image.url"
                            alt="Результат генерации"
                            class="aspect-square w-full object-cover"
                        />
                    </button>
                </div>
            </div>
        </template>
    </div>
</template>
