import type {
    Generation,
    GenerationEstimate,
    GenerationEstimateRequest,
    GenerationModel,
    GenerationPage,
    GenerationStartRequest,
    GenerationStartResult,
    GenerationsAdapter,
} from '@iimba/image-editor';

/** Адреса JSON-контура редактора. */
export interface GenerationsRoutes {
    readonly models: string;
    readonly estimate: string;
    readonly generations: string;
    /** Адрес одной генерации: `{generation}` заменяется её идентификатором. */
    readonly generation: string;
}

/** Адреса контура по умолчанию. */
export const DEFAULT_ROUTES: GenerationsRoutes = {
    models: '/app/image-editor/image-models',
    estimate: '/app/image-editor/image-generations/estimate',
    generations: '/app/image-editor/image-generations',
    generation: '/app/image-editor/image-generations/{generation}',
};

/** Из чего собирается адаптер. */
export interface GenerationsAdapterOptions {
    /** Токен CSRF из мета-тега страницы: изменяющий запрос без него не проходит. */
    readonly csrfToken: string;
    /** Режим генерации, модели которого показывает форма. */
    readonly mode?: string;
    readonly routes?: GenerationsRoutes;
    /** Чем выполнять запрос. Подменяется в тестах. */
    readonly fetchJson?: typeof fetch;
}

/**
 * Адаптер генераций поверх JSON-маршрутов приложения. Плагин редактора адресов
 * не знает и в сеть не ходит: сюда приходят только его четыре операции плюс
 * перечень моделей для формы.
 */
export function createGenerationsAdapter(options: GenerationsAdapterOptions): GenerationsAdapter {
    const routes = options.routes ?? DEFAULT_ROUTES;
    const mode = options.mode ?? 'text_to_image';
    const send = options.fetchJson ?? globalThis.fetch.bind(globalThis);

    async function request(url: string, init?: RequestInit): Promise<unknown> {
        const response = await send(url, {
            ...init,
            credentials: 'same-origin',
            headers: {
                Accept: 'application/json',
                'X-Requested-With': 'XMLHttpRequest',
                ...(init?.body === undefined
                    ? {}
                    : { 'Content-Type': 'application/json', 'X-CSRF-TOKEN': options.csrfToken }),
                ...init?.headers,
            },
        });

        if (!response.ok) {
            throw new Error(await describeFailure(response));
        }

        return response.json();
    }

    return {
        async listModels(): Promise<readonly GenerationModel[]> {
            const payload = await request(`${routes.models}?mode=${encodeURIComponent(mode)}`);

            return readArray(payload, 'models') as readonly GenerationModel[];
        },

        async listGenerations(cursor: string | null): Promise<GenerationPage> {
            const query = cursor === null ? '' : `?cursor=${encodeURIComponent(cursor)}`;
            const payload = await request(`${routes.generations}${query}`);

            return {
                generations: readArray(payload, 'generations') as readonly Generation[],
                nextCursor: readString(payload, 'nextCursor'),
            };
        },

        async estimatePrice(estimate: GenerationEstimateRequest): Promise<GenerationEstimate> {
            const payload = await request(routes.estimate, {
                method: 'POST',
                body: JSON.stringify(estimate),
            });

            return payload as GenerationEstimate;
        },

        async startGeneration(start: GenerationStartRequest): Promise<GenerationStartResult> {
            const payload = await request(routes.generations, {
                method: 'POST',
                body: JSON.stringify(start),
            });

            return payload as GenerationStartResult;
        },

        async getGeneration(id: number): Promise<Generation> {
            const payload = await request(routes.generation.replace('{generation}', String(id)));

            return payload as Generation;
        },
    };
}

/**
 * Отказ маршрута словами пользователя. Неверный ввод приходит с перечнем
 * полей, остальное — кодом ответа: редактор показывает это текстом
 * в своём интерфейсе, а не в консоли браузера.
 */
async function describeFailure(response: Response): Promise<string> {
    if (response.status === 404) {
        return 'Запись не найдена: возможно, её удалили.';
    }

    if (response.status === 401 || response.status === 419) {
        return 'Сессия закончилась. Обновите страницу и войдите заново.';
    }

    if (response.status === 422) {
        return await describeValidationFailure(response);
    }

    return `Запрос не выполнен: сервер ответил ${response.status}.`;
}

/** Первое сообщение о неверном вводе или общее объяснение. */
async function describeValidationFailure(response: Response): Promise<string> {
    try {
        const payload: unknown = await response.json();

        if (typeof payload === 'object' && payload !== null) {
            const errors = (payload as { errors?: Record<string, string[]> }).errors;
            const first = errors === undefined ? undefined : Object.values(errors)[0]?.[0];

            if (typeof first === 'string') {
                return first;
            }

            const message = (payload as { message?: unknown }).message;

            if (typeof message === 'string') {
                return message;
            }
        }
    } catch {
        // Тело ответа не разобрано: остаётся общее объяснение.
    }

    return 'Запрос не принят: проверьте заполненные поля.';
}

/** Массив по имени поля или пустой массив, если поля нет. */
function readArray(payload: unknown, key: string): readonly unknown[] {
    if (typeof payload !== 'object' || payload === null) {
        return [];
    }

    const value = (payload as Record<string, unknown>)[key];

    return Array.isArray(value) ? value : [];
}

/** Строка по имени поля или `null`. */
function readString(payload: unknown, key: string): string | null {
    if (typeof payload !== 'object' || payload === null) {
        return null;
    }

    const value = (payload as Record<string, unknown>)[key];

    return typeof value === 'string' && value !== '' ? value : null;
}
