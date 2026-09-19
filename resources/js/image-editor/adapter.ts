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
import type { RequestOptions } from './request';
import { createJsonRequest, readArray, readString } from './request';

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
export interface GenerationsAdapterOptions extends RequestOptions {
    /** Режим генерации, модели которого показывает форма. */
    readonly mode?: string;
    readonly routes?: GenerationsRoutes;
}

/**
 * Адаптер генераций поверх JSON-маршрутов приложения. Плагин редактора адресов
 * не знает и в сеть не ходит: сюда приходят только его четыре операции плюс
 * перечень моделей для формы.
 */
export function createGenerationsAdapter(options: GenerationsAdapterOptions): GenerationsAdapter {
    const routes = options.routes ?? DEFAULT_ROUTES;
    const mode = options.mode ?? 'text_to_image';
    const request = createJsonRequest(options);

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
