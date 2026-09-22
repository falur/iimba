/**
 * Список слоёв показывается в обратном порядке: верхний слой — сверху списка,
 * как его видит человек. Документ же хранит объекты снизу вверх, поэтому место
 * в списке и место в документе — разные числа.
 */

/** Место объекта в документе по его месту в списке слоёв. */
export function documentIndexFromListIndex(listIndex: number, count: number): number {
    return count - 1 - listIndex;
}

/** Место объекта в списке слоёв по его месту в документе. */
export function listIndexFromDocumentIndex(documentIndex: number, count: number): number {
    return count - 1 - documentIndex;
}

/**
 * Место в документе для объекта, перенесённого на это место в списке слоёв.
 * Место за краями списка зажимается в его пределы: перенос выше верхнего
 * оставляет объект верхним.
 */
export function documentIndexForListDrop(toListIndex: number, count: number): number {
    const target = Math.min(Math.max(toListIndex, 0), Math.max(count - 1, 0));

    return Math.max(documentIndexFromListIndex(target, count), 0);
}

/** Промежуток вставки учитывает удаление перетаскиваемой строки из списка. */
export function documentIndexForInsertion(from: number, slot: number, count: number): number {
    return documentIndexForListDrop(slot > from ? slot - 1 : slot, count);
}
