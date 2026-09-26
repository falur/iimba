/**
 * Состояние сохранения текущего проекта. `pending` — действие завершено,
 * а срок отправки ещё не вышел; `unsaved` — отправка сорвалась, и работа
 * осталась на сервере прежней. Разные они потому, что человек по признаку
 * отличает обычную работу от сбоя: одна подпись на оба случая не говорит
 * ни о чём.
 */
export type ProjectSaveState = 'saved' | 'pending' | 'saving' | 'unsaved';

/** Через сколько после последнего действия уходит отправка, миллисекунды. */
export const DEFAULT_AUTOSAVE_DELAY_MS = 2000;

/** Отложить вызов; возвращает способ отменить отсрочку. */
export type Defer = (callback: () => void, delayMs: number) => () => void;

/** Настройки отложенной отправки. */
export interface AutosaveOptions {
    /**
     * Отправить документ. Отказ выражается исключением. Поднятый признак
     * означает уход со страницы: отправка идёт из закрываемой вкладки.
     */
    send(isLeavingPage: boolean): Promise<void>;
    /** Через сколько после последнего изменения уходит отправка. */
    readonly delayMs?: number;
    /** Состояние сохранения изменилось. */
    onStateChange?(state: ProjectSaveState): void;
    /**
     * Отправка не прошла. Зовётся один раз на череду неудач подряд: повторять
     * одно и то же сообщение на каждую попытку — значит засыпать им человека.
     */
    onFailure?(error: unknown): void;
    /** Чем откладывается отправка. Подменяется в тестах: часов у логики нет. */
    readonly defer?: Defer;
}

/**
 * Отложенная отправка документа: срок, принудительная отправка и правило
 * «одна отправка за раз». DOM здесь нет намеренно — иначе главное правило
 * сохранения работы проверялось бы только руками.
 */
export interface Autosave {
    /** Отметить завершённое изменение: срок отправки отсчитывается заново. */
    markChanged(): void;
    /**
     * Отправить не дожидаясь срока и дождаться исхода. Поднятый признак
     * означает уход со страницы и доходит до самой отправки.
     */
    flush(isLeavingPage?: boolean): Promise<void>;
    /** Есть ли изменение, которое ещё не ушло. */
    hasPendingChanges(): boolean;
    /** Забыть неотправленное: документ сменился, и отправлять его некуда. */
    reset(): void;
    /** Снять отложенную отправку: редактор уничтожается. */
    dispose(): void;
}

/**
 * Отложенная отправка с правилом одной отправки за раз.
 *
 * Каждое изменение сдвигает срок, поэтому серия штрихов кистью уходит одной
 * отправкой. Изменение, случившееся во время отправки, уходит следующей —
 * иначе две отправки одного проекта обгоняли бы друг друга, и в базе
 * оказывалась бы не последняя сцена. Неудачная отправка оставляет изменение
 * неотправленным: оно уйдёт со следующим изменением или с принудительной
 * отправкой, сделанную работу редактор не трогает, а причину отказа объясняет
 * словами — иначе человек продолжал бы рисовать в уверенности, что всё
 * сохраняется.
 */
export function createAutosave(options: AutosaveOptions): Autosave {
    const delayMs = options.delayMs ?? DEFAULT_AUTOSAVE_DELAY_MS;
    const defer = options.defer ?? deferWithTimer;

    let cancelDeferred: (() => void) | null = null;
    let hasChanges = false;
    let running: Promise<void> | null = null;
    let state: ProjectSaveState = 'saved';

    /** Об этой череде неудач уже сказано: второй раз о ней не говорят. */
    let hasReportedFailure = false;

    function setState(next: ProjectSaveState): void {
        if (state === next) {
            return;
        }

        state = next;
        options.onStateChange?.(next);
    }

    function stopDeferred(): void {
        if (cancelDeferred !== null) {
            cancelDeferred();
            cancelDeferred = null;
        }
    }

    async function send(isLeavingPage: boolean): Promise<void> {
        if (!hasChanges) {
            return;
        }

        hasChanges = false;
        setState('saving');

        try {
            await options.send(isLeavingPage);
        } catch (error) {
            hasChanges = true;
            setState('unsaved');

            if (!hasReportedFailure) {
                hasReportedFailure = true;
                options.onFailure?.(error);
            }

            return;
        }

        hasReportedFailure = false;

        // Пока отправка шла, работу продолжали: её уносит следующая отправка.
        if (hasChanges) {
            await send(isLeavingPage);

            return;
        }

        setState('saved');
    }

    function run(isLeavingPage: boolean): Promise<void> {
        stopDeferred();

        if (running !== null) {
            return running;
        }

        running = send(isLeavingPage).finally(() => {
            running = null;
        });

        return running;
    }

    return {
        markChanged(): void {
            hasChanges = true;

            // Сорвавшуюся отправку следующее действие не гасит: работа
            // от нового штриха сохранённой не стала, и признак отказа держится
            // до удачной отправки.
            if (state !== 'unsaved') {
                setState('pending');
            }

            stopDeferred();

            cancelDeferred = defer(() => {
                cancelDeferred = null;
                void run(false);
            }, delayMs);
        },
        async flush(isLeavingPage = false): Promise<void> {
            stopDeferred();

            if (running !== null) {
                await running;
            }

            if (hasChanges) {
                await run(isLeavingPage);
            }
        },
        hasPendingChanges: () => hasChanges,
        reset(): void {
            stopDeferred();
            hasChanges = false;
            hasReportedFailure = false;
            setState('saved');
        },
        dispose(): void {
            stopDeferred();
        },
    };
}

function deferWithTimer(callback: () => void, delayMs: number): () => void {
    const timer = globalThis.setTimeout(callback, delayMs);

    return () => {
        globalThis.clearTimeout(timer);
    };
}
