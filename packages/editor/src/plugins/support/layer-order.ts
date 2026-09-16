/**
 * Порядок слоёв. Документ хранит объекты снизу вверх — первый лежит под всеми,
 * а список слоёв показывает их сверху вниз, как принято в редакторах.
 * Перевод между двумя порядками живёт здесь, чтобы не расходиться в разных местах.
 */

/** Переводит номер в документе в номер строки списка слоёв. */
export function toListIndex(documentIndex: number, count: number): number {
    return count - 1 - documentIndex;
}

/** Переводит номер строки списка слоёв в номер в документе. */
export function toDocumentIndex(listIndex: number, count: number): number {
    return count - 1 - listIndex;
}

/** Отдаёт объекты в том порядке, в котором их показывает список слоёв. */
export function listedLayers<TItem>(objects: readonly TItem[]): readonly TItem[] {
    return [...objects].reverse();
}
