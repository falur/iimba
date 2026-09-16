import type { Disposer } from '../../core/events.ts';
import type {
    GenerationMode,
    GenerationModel,
    GenerationRecord,
    GenerationRequest,
    GenerationsAdapter,
} from './types.ts';
import { isFinished } from './types.ts';

/**
 * Состояние панели генераций без DOM: форма, перечень и опрос запущенных
 * генераций. Панель только отражает это состояние, а плагин связывает его
 * с холстом.
 */

/** Чем занята форма запуска прямо сейчас. */
export type LaunchPhase = 'ожидание' | 'отправка' | 'отказ' | 'в очереди' | 'выполняется' | 'готово' | 'ошибка';

export type GenerationsSnapshot = {
    readonly mode: GenerationMode;
    readonly models: readonly GenerationModel[];
    readonly selectedModelId: number | null;
    readonly prompt: string;
    readonly parameters: readonly { readonly name: string; readonly value: string }[];
    readonly imagesCount: number;
    readonly estimatedPrice: number | null;
    readonly resultSize: { readonly width: number; readonly height: number } | null;
    readonly launch: LaunchPhase;
    /** Причина отказа словами вместе с её мерой. */
    readonly refusalMessage: string | null;
    /** Запущенные в этот заход генерации, свежие сверху. */
    readonly started: readonly GenerationRecord[];
    /** Готовые генерации пользователя постранично. */
    readonly listed: readonly GenerationRecord[];
    readonly nextCursor: string | null;
    readonly isListLoading: boolean;
    readonly error: string | null;
};

/** Отложенный вызов: в тестах его заменяют, чтобы не ждать настоящего времени. */
export type Scheduler = (callback: () => void, delayMs: number) => Disposer;

export type GenerationsStateOptions = {
    readonly adapter: GenerationsAdapter;
    /** Как часто спрашивать состояние запущенной генерации. */
    readonly pollIntervalMs?: number;
    readonly mode?: GenerationMode;
    readonly schedule?: Scheduler;
};

export type GenerationsState = {
    getSnapshot(): GenerationsSnapshot;
    subscribe(listener: (snapshot: GenerationsSnapshot) => void): Disposer;
    loadModels(): Promise<void>;
    selectModel(id: number): void;
    setPrompt(prompt: string): void;
    setParameter(name: string, value: string): void;
    setImagesCount(count: number): void;
    /** Пересчитывает примерную цену по текущим значениям формы. */
    estimate(): Promise<void>;
    start(): Promise<void>;
    /** Догружает следующую страницу перечня готовых генераций. */
    loadMore(): Promise<void>;
    /** Останавливает опрос: панель снята или редактор уничтожен. */
    destroy(): void;
};

export const defaultPollIntervalMs = 3000;

const defaultSchedule: Scheduler = (callback, delayMs) => {
    const timer = setTimeout(callback, delayMs);

    return () => clearTimeout(timer);
};

export function createGenerationsState(options: GenerationsStateOptions): GenerationsState {
    const { adapter } = options;
    const pollIntervalMs = options.pollIntervalMs ?? defaultPollIntervalMs;
    const schedule = options.schedule ?? defaultSchedule;

    const listeners = new Set<(snapshot: GenerationsSnapshot) => void>();
    const pending = new Map<number, Disposer>();
    let isDestroyed = false;

    let snapshot: GenerationsSnapshot = {
        mode: options.mode ?? 'text_to_image',
        models: [],
        selectedModelId: null,
        prompt: '',
        parameters: [],
        imagesCount: 1,
        estimatedPrice: null,
        resultSize: null,
        launch: 'ожидание',
        refusalMessage: null,
        started: [],
        listed: [],
        nextCursor: null,
        isListLoading: false,
        error: null,
    };

    function update(changes: Partial<GenerationsSnapshot>): void {
        snapshot = { ...snapshot, ...changes };

        for (const listener of [...listeners]) {
            listener(snapshot);
        }
    }

    function selectedModel(): GenerationModel | null {
        return snapshot.models.find((model) => model.id === snapshot.selectedModelId) ?? null;
    }

    function request(): GenerationRequest | null {
        const model = selectedModel();

        return model === null
            ? null
            : {
                  imageModelId: model.id,
                  prompt: snapshot.prompt,
                  parameters: snapshot.parameters,
                  imagesCount: snapshot.imagesCount,
              };
    }

    /** Ошибка адаптера показывается пользователем текстом, а не падением панели. */
    async function guard<TResult>(action: () => Promise<TResult>): Promise<TResult | null> {
        try {
            const result = await action();

            if (snapshot.error !== null) {
                update({ error: null });
            }

            return result;
        } catch (error) {
            update({
                error:
                    error instanceof Error
                        ? `Не удалось связаться с сервером. ${error.message}`
                        : 'Не удалось связаться с сервером.',
            });

            return null;
        }
    }

    function watch(generation: GenerationRecord): void {
        if (isDestroyed || isFinished(generation.status)) {
            return;
        }

        const stop = schedule(() => {
            pending.delete(generation.id);

            void guard(async () => {
                const fresh = await adapter.getGeneration(generation.id);

                replaceStarted(fresh);

                if (snapshot.started[0]?.id === fresh.id) {
                    update({ launch: phaseOf(fresh) });
                }

                watch(fresh);

                return fresh;
            });
        }, pollIntervalMs);

        pending.set(generation.id, stop);
    }

    function replaceStarted(generation: GenerationRecord): void {
        const started = snapshot.started.map((item) =>
            item.id === generation.id ? generation : item,
        );

        update({ started });
    }

    function phaseOf(generation: GenerationRecord): LaunchPhase {
        switch (generation.status) {
            case 'queued':
                return 'в очереди';
            case 'running':
                return 'выполняется';
            case 'succeeded':
                return 'готово';
            default:
                return 'ошибка';
        }
    }

    return {
        getSnapshot: () => snapshot,
        subscribe(listener: (snapshot: GenerationsSnapshot) => void): Disposer {
            listeners.add(listener);

            return () => {
                listeners.delete(listener);
            };
        },
        async loadModels(): Promise<void> {
            const models = await guard(() => adapter.listModels(snapshot.mode));

            if (models === null) {
                return;
            }

            update({ models });

            const first = models[0];

            if (snapshot.selectedModelId === null && first !== undefined) {
                this.selectModel(first.id);
                // Цена объявляется за фактические стороны результата, а их знает только контур.
                await this.estimate();
            }
        },
        selectModel(id: number): void {
            const model = snapshot.models.find((item) => item.id === id) ?? null;

            if (model === null) {
                return;
            }

            update({
                selectedModelId: id,
                imagesCount: 1,
                estimatedPrice: model.estimatedPrice,
                parameters: model.parameters
                    .map((parameter) => ({ name: parameter.name, value: parameter.values[0] ?? '' }))
                    .filter((parameter) => parameter.value !== ''),
            });
        },
        setPrompt(prompt: string): void {
            update({ prompt });
        },
        setParameter(name: string, value: string): void {
            const known = snapshot.parameters.some((parameter) => parameter.name === name);

            update({
                parameters: known
                    ? snapshot.parameters.map((parameter) =>
                          parameter.name === name ? { name, value } : parameter,
                      )
                    : [...snapshot.parameters, { name, value }],
            });
        },
        setImagesCount(count: number): void {
            const model = selectedModel();
            const maximum = model?.maxImages ?? 1;

            update({ imagesCount: Math.min(Math.max(Math.trunc(count), 1), Math.max(maximum, 1)) });
        },
        async estimate(): Promise<void> {
            const current = request();

            if (current === null) {
                return;
            }

            const price = await guard(() => adapter.estimatePrice(current));

            if (price !== null) {
                update({ estimatedPrice: price.estimatedPrice, resultSize: price.resultSize });
            }
        },
        async start(): Promise<void> {
            const current = request();

            if (current === null || snapshot.launch === 'отправка') {
                return;
            }

            update({ launch: 'отправка', refusalMessage: null });

            const result = await guard(() => adapter.startGeneration(current));

            if (result === null) {
                update({ launch: 'ожидание' });

                return;
            }

            if (!result.isStarted || result.generationId === null) {
                // Отказ оставляет форму заполненной: запуск повторяют, ничего не набирая заново.
                update({ launch: 'отказ', refusalMessage: result.refusalMessage });

                return;
            }

            const generation = await guard(() => adapter.getGeneration(result.generationId ?? 0));

            if (generation === null) {
                update({ launch: 'ожидание' });

                return;
            }

            update({
                launch: phaseOf(generation),
                prompt: '',
                refusalMessage: null,
                started: [generation, ...snapshot.started],
            });

            watch(generation);
        },
        async loadMore(): Promise<void> {
            if (snapshot.isListLoading) {
                return;
            }

            update({ isListLoading: true });

            const page = await guard(() => adapter.listGenerations(snapshot.nextCursor));

            if (page === null) {
                update({ isListLoading: false });

                return;
            }

            update({
                listed: [...snapshot.listed, ...page.generations],
                nextCursor: page.nextCursor,
                isListLoading: false,
            });
        },
        destroy(): void {
            isDestroyed = true;

            for (const stop of pending.values()) {
                stop();
            }

            pending.clear();
            listeners.clear();
        },
    };
}
