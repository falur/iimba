/**
 * Контракт адаптера генераций. Плагин сам в сеть не ходит и адресов приложения
 * не знает: эти операции ему передают снаружи одним объектом. Тот же плагин
 * работает и с заглушкой в тестах, и с другим источником изображений.
 */

/** Режим генерации: создание по промпту или изменение исходного изображения. */
export type GenerationMode = 'text_to_image' | 'image_edit';

/** Параметр модели с допустимыми значениями. */
export type GenerationModelParameter = {
    readonly name: string;
    readonly title: string;
    readonly values: readonly string[];
};

/** Модель в выборе пользователя. */
export type GenerationModel = {
    readonly id: number;
    readonly name: string;
    readonly description: string | null;
    readonly maxImages: number;
    readonly parameters: readonly GenerationModelParameter[];
    readonly estimatedPrice: number;
};

/** Запрос генерации: то, что пользователь собрал в форме. */
export type GenerationRequest = {
    readonly imageModelId: number;
    readonly prompt: string;
    readonly parameters: readonly { readonly name: string; readonly value: string }[];
    readonly imagesCount: number;
};

/** Примерная цена и фактические стороны результата. */
export type PriceEstimate = {
    readonly estimatedPrice: number | null;
    readonly resultSize: { readonly width: number; readonly height: number } | null;
};

/** Итог запуска: принятый запуск несёт идентификатор, отказ — причину словами. */
export type StartResult = {
    readonly isStarted: boolean;
    readonly generationId: number | null;
    readonly refusalMessage: string | null;
};

/** Изображение генерации: адрес файла и его стороны. */
export type GenerationImage = {
    readonly url: string;
    readonly width: number;
    readonly height: number;
};

/** Состояние генерации на стороне приложения. */
export type GenerationStatus = 'queued' | 'running' | 'succeeded' | 'failed' | 'cancelled';

/** Генерация пользователя. */
export type GenerationRecord = {
    readonly id: number;
    readonly status: GenerationStatus;
    readonly statusLabel: string;
    readonly prompt: string;
    readonly modelName: string;
    readonly createdAt: string | null;
    readonly failureMessage: string | null;
    readonly images: readonly GenerationImage[];
};

/** Страница перечня генераций и курсор следующей. */
export type GenerationPage = {
    readonly generations: readonly GenerationRecord[];
    readonly nextCursor: string | null;
};

/** Операции, которыми плагин добирается до генераций пользователя. */
export type GenerationsAdapter = {
    listModels(mode: GenerationMode): Promise<readonly GenerationModel[]>;
    listGenerations(cursor: string | null): Promise<GenerationPage>;
    estimatePrice(request: GenerationRequest): Promise<PriceEstimate>;
    startGeneration(request: GenerationRequest): Promise<StartResult>;
    getGeneration(id: number): Promise<GenerationRecord>;
};

/** Завершена ли генерация: дальше её состояние не меняется. */
export function isFinished(status: GenerationStatus): boolean {
    return status === 'succeeded' || status === 'failed' || status === 'cancelled';
}
