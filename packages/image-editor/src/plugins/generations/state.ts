import type { Generation, GenerationStartResult, GenerationStatus } from './adapter';

/**
 * Состояние запуска генерации внутри редактора. Пока форма открыта — ожидание;
 * отказ оставляет форму заполненной; принятый запуск ведёт генерацию по её
 * собственным состояниям до готового результата или ошибки.
 */
export type GenerationRunState =
    | 'idle'
    | 'refused'
    | 'queued'
    | 'running'
    | 'succeeded'
    | 'failed'
    | 'cancelled';

/**
 * Завершена ли генерация: дальше её состояние не меняется, и опрашивать
 * её больше незачем.
 */
export function isFinishedStatus(status: GenerationStatus): boolean {
    return status === 'succeeded' || status === 'failed' || status === 'cancelled';
}

/**
 * Нужно ли опрашивать состояние генерации. Опрос прекращается сам, когда
 * генерация завершилась или отказала: иначе он шёл бы, пока открыта вкладка.
 */
export function shouldPollGeneration(generation: Generation | null): boolean {
    return generation === null || !isFinishedStatus(generation.status);
}

/**
 * Состояние запуска по последнему ответу на запуск и последнему состоянию
 * генерации. Отказ старше любого состояния: запуска не было.
 */
export function runStateOf(
    start: GenerationStartResult | null,
    generation: Generation | null,
): GenerationRunState {
    if (start === null) {
        return 'idle';
    }

    if (!start.isStarted) {
        return 'refused';
    }

    return generation === null ? 'queued' : generation.status;
}

/**
 * Можно ли вставить результат генерации на холст: годится только готовая
 * генерация, у которой остались файлы.
 */
export function isInsertable(generation: Generation): boolean {
    return generation.status === 'succeeded' && generation.images.length > 0;
}
