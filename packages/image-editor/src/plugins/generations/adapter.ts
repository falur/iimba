/**
 * Данные генераций приходят в плагин снаружи. Плагин сам в сеть не ходит
 * и адресов приложения не знает: он вызывает операции этого объекта.
 * Поэтому тот же плагин работает и с заглушкой в тестах, и с другим
 * источником изображений.
 */

/** Состояние генерации. */
export type GenerationStatus = 'queued' | 'running' | 'succeeded' | 'failed' | 'cancelled';

/** Изображение результата с адресом и сторонами. */
export interface GenerationImage {
    readonly url: string;
    /** Стороны известны не у всех генераций: тогда их читает браузер из файла. */
    readonly width: number | null;
    readonly height: number | null;
}

/** Генерация пользователя. */
export interface Generation {
    readonly id: number;
    readonly status: GenerationStatus;
    /** Состояние словами: перевод приходит с сервера. */
    readonly statusLabel: string;
    readonly prompt: string;
    readonly modelName: string;
    readonly createdAt: string | null;
    /** Причина отказа словами; `null` — генерация не отказала. */
    readonly failureMessage: string | null;
    readonly images: readonly GenerationImage[];
}

/** Страница готовых генераций. */
export interface GenerationPage {
    readonly generations: readonly Generation[];
    /** Курсор следующей страницы; `null` — конец списка. */
    readonly nextCursor: string | null;
}

/** Параметр генерации с допустимыми значениями. */
export interface GenerationModelParameter {
    readonly name: string;
    /** Подпись для человека. */
    readonly label: string;
    readonly values: readonly string[];
}

/** Модель в выборе пользователя. */
export interface GenerationModel {
    readonly id: number;
    readonly name: string;
    readonly description: string | null;
    readonly maxImages: number;
    readonly parameters: readonly GenerationModelParameter[];
    /** Примерная цена при значениях по умолчанию. */
    readonly estimatedPrice: number;
}

/** Выбранное значение параметра генерации. */
export interface GenerationParameter {
    readonly name: string;
    readonly value: string;
}

/** Исходная картинка для изменения; слой сохраняется до выбора результата. */
export interface GenerationSourceImage extends GenerationImage {
    readonly name: string;
    readonly layerId?: string;
}

/** Запрос примерной цены. */
export interface GenerationEstimateRequest {
    readonly inputPixels?: number;
    readonly imageModelId: number;
    readonly prompt: string;
    readonly parameters: readonly GenerationParameter[];
    readonly imagesCount: number;
}

/** Примерная цена и фактические стороны результата. */
export interface GenerationEstimate {
    /** Цена в копейках; `null` — объявить её нельзя. */
    readonly estimatedPrice: number | null;
    readonly resultSize: { readonly width: number; readonly height: number } | null;
}

/** Запрос запуска генерации. */
export interface GenerationStartRequest extends GenerationEstimateRequest {
    /** Готовая генерация, результат которой становится исходным изображением. */
    readonly sourceGenerationId?: number | null;
    readonly sourceImage?: GenerationSourceImage;
}

/** Итог запуска: принят или отказан с причиной и её мерой. */
export interface GenerationStartResult {
    readonly isStarted: boolean;
    readonly generationId: number | null;
    readonly refusalReason: string | null;
    /** Причина словами вместе с её мерой: недостающей суммой или числом мест. */
    readonly refusalMessage: string | null;
    readonly shortfallAmount: number;
    readonly pendingCount: number;
}

/** Операции, которые плагину генераций передают снаружи. */
export interface GenerationsAdapter {
    /** Модели, доступные для новой генерации. */
    listModels(): Promise<readonly GenerationModel[]>;
    /** Страница готовых генераций пользователя. */
    listGenerations(cursor: string | null): Promise<GenerationPage>;
    /** Примерная цена при выбранных параметрах. */
    estimatePrice(request: GenerationEstimateRequest): Promise<GenerationEstimate>;
    /** Запуск генерации. */
    startGeneration(request: GenerationStartRequest): Promise<GenerationStartResult>;
    /** Состояние ранее запущенной генерации. */
    getGeneration(id: number): Promise<Generation>;
}
