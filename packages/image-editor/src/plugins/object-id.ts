/**
 * Идентификатор нового объекта сцены. Документ живёт в браузере и на сервер
 * не уходит, поэтому случайного идентификатора достаточно: сталкиваться
 * ему не с кем.
 */
export function createObjectId(type: string): string {
    return `${type}-${Math.random().toString(36).slice(2, 10)}${Date.now().toString(36)}`;
}
