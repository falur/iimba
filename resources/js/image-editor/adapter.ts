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
    const fetchSource = options.fetchJson ?? globalThis.fetch.bind(globalThis);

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
            let body: string | FormData = JSON.stringify(start);
            if (start.sourceImage) {
                let response: Response;
                try { response = await fetchSource(start.sourceImage.url, { credentials: 'omit' }); }
                catch { throw new Error('Исходное изображение не загрузилось. Попробуйте ещё раз.'); }
                if (!response.ok) throw new Error('Исходное изображение недоступно. Выберите другое.');
                const blob = await response.blob();
                const extension = { 'image/jpeg': 'jpg', 'image/png': 'png', 'image/webp': 'webp' }[blob.type];
                if (!extension) throw new Error('Для изменения подходят изображения JPEG, PNG и WebP.');
                if (blob.size > 20 * 1024 * 1024) throw new Error('Исходное изображение должно быть не больше 20 МБ.');
                const form = new FormData();
                body = form;
                form.append('imageModelId', String(start.imageModelId));
                form.append('prompt', start.prompt);
                form.append('imagesCount', String(start.imagesCount));
                start.parameters.forEach((parameter, index) => {
                    form.append(`parameters[${index}][name]`, parameter.name);
                    form.append(`parameters[${index}][value]`, parameter.value);
                });
                form.append('sourceFile', new File([blob], `source.${extension}`, { type: blob.type }));
            }
            const payload = await request(routes.generations, { method: 'POST', body });

            return payload as GenerationStartResult;
        },

        async getGeneration(id: number): Promise<Generation> {
            const payload = await request(routes.generation.replace('{generation}', String(id)));

            return payload as Generation;
        },
    };
}
