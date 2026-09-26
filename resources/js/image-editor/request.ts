/**
 * Общий транспорт адаптеров редактора: заголовки контура, токен CSRF
 * на изменяющем запросе и разбор отказов словами. Адаптеры генераций
 * и галереи ходят к приложению одинаково, и второй свод правил здесь
 * был бы источником расхождений.
 */

/** Из чего собирается транспорт. */
export interface RequestOptions {
    /** Токен CSRF из мета-тега страницы: изменяющий запрос без него не проходит. */
    readonly csrfToken: string;
    /** Чем выполнять запрос. Подменяется в тестах. */
    readonly fetchJson?: typeof fetch;
}

/** Запрос к JSON-маршруту контура. */
export type JsonRequest = (url: string, init?: RequestInit) => Promise<unknown>;

/**
 * Запрос к контуру редактора. Тело формой уходит без заголовка типа
 * содержимого: его вместе с границей частей проставляет браузер сам,
 * а навязанный заголовок разбор формы на сервере сломал бы.
 */
export function createJsonRequest(options: RequestOptions): JsonRequest {
    const send = options.fetchJson ?? globalThis.fetch.bind(globalThis);

    return async function request(url: string, init?: RequestInit): Promise<unknown> {
        let response: Response;

        // Сорвавшийся запрос объясняется словами здесь же: его сообщение
        // редактор показывает пользователю текстом, а `Failed to fetch`
        // от браузера ему ничего не говорит.
        try {
            response = await send(url, {
                ...init,
                credentials: 'same-origin',
                headers: {
                    Accept: 'application/json',
                    'X-Requested-With': 'XMLHttpRequest',
                    ...(typeof init?.body === 'string'
                        ? { 'Content-Type': 'application/json' }
                        : {}),
                    ...(isMutating(init?.method) ? { 'X-CSRF-TOKEN': options.csrfToken } : {}),
                    ...init?.headers,
                },
            });
        } catch {
            throw new Error('Сеть недоступна: проверьте соединение и попробуйте ещё раз.');
        }

        if (!response.ok) {
            throw new Error(await describeFailure(response));
        }

        return readBody(response);
    };
}

/** Меняет ли запрос состояние: такому нужен токен CSRF. */
function isMutating(method?: string): boolean {
    const verb = (method ?? 'GET').toUpperCase();

    return verb !== 'GET' && verb !== 'HEAD';
}

/** Тело ответа или `null`, когда его нет: удаление отвечает 204 без тела. */
async function readBody(response: Response): Promise<unknown> {
    if (response.status === 204) {
        return null;
    }

    try {
        return await response.json();
    } catch {
        throw new Error('Ответ сервера не разобран: попробуйте ещё раз.');
    }
}

/**
 * Отказ маршрута словами пользователя. Неверный ввод приходит с перечнем
 * полей, остальное — кодом ответа: редактор показывает это текстом
 * в своём интерфейсе, а не в консоли браузера.
 */
export async function describeFailure(response: Response): Promise<string> {
    if (response.status === 404) {
        return 'Запись не найдена: возможно, её удалили.';
    }

    if (response.status === 401 || response.status === 419) {
        return 'Сессия закончилась. Обновите страницу и войдите заново.';
    }

    if (response.status === 413) {
        return 'Файл слишком большой: сервер его не принял.';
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
export function readArray(payload: unknown, key: string): readonly unknown[] {
    if (typeof payload !== 'object' || payload === null) {
        return [];
    }

    const value = (payload as Record<string, unknown>)[key];

    return Array.isArray(value) ? value : [];
}

/** Строка по имени поля или `null`. */
export function readString(payload: unknown, key: string): string | null {
    if (typeof payload !== 'object' || payload === null) {
        return null;
    }

    const value = (payload as Record<string, unknown>)[key];

    return typeof value === 'string' && value !== '' ? value : null;
}

/** Целое по имени поля или `0`, если поля нет. */
export function readNumber(payload: unknown, key: string): number {
    if (typeof payload !== 'object' || payload === null) {
        return 0;
    }

    const value = (payload as Record<string, unknown>)[key];

    return typeof value === 'number' ? value : 0;
}
