import type { EditorDocument } from './document';
import type { SceneObjectTypeRegistry } from './object-types';
import type { DeserializationResult } from './serialization';
import { deserializeDocument, serializeDocument } from './serialization';

/** Ключ, под которым черновик лежит в хранилище браузера. */
export const DRAFT_STORAGE_KEY = 'iimba-image-editor:draft';

/**
 * Хранилище черновика. Описано контрактом, а не `localStorage` напрямую:
 * так черновик проверяется тестами, а редактор переживает браузер, в котором
 * хранилище закрыто настройками приватности.
 */
export interface DraftStorage {
    getItem(key: string): string | null;
    setItem(key: string, value: string): void;
    removeItem(key: string): void;
}

/**
 * Сохранить черновик. Отказ хранилища — не повод рушить редактор: работа
 * продолжается, просто без черновика.
 */
export function saveDraft(
    storage: DraftStorage,
    document: EditorDocument,
    registry: SceneObjectTypeRegistry,
    key: string = DRAFT_STORAGE_KEY,
): boolean {
    try {
        storage.setItem(key, JSON.stringify(serializeDocument(document, registry)));

        return true;
    } catch {
        return false;
    }
}

/**
 * Прочитать черновик. `null` — черновика нет или он нечитаем; разобранный
 * документ приходит вместе с предупреждениями об отброшенных объектах.
 */
export function readDraft(
    storage: DraftStorage,
    registry: SceneObjectTypeRegistry,
    key: string = DRAFT_STORAGE_KEY,
): DeserializationResult | null {
    let raw: string | null;

    try {
        raw = storage.getItem(key);
    } catch {
        return null;
    }

    if (raw === null || raw === '') {
        return null;
    }

    try {
        return deserializeDocument(JSON.parse(raw), registry);
    } catch {
        return {
            document: null,
            warnings: ['Черновик не прочитан: сохранённое значение испорчено.'],
        };
    }
}

/**
 * Забыть черновик.
 */
export function discardDraft(storage: DraftStorage, key: string = DRAFT_STORAGE_KEY): void {
    try {
        storage.removeItem(key);
    } catch {
        // Хранилище закрыто настройками приватности: забывать нечего.
    }
}

/**
 * Хранилище браузера или `null`, если оно недоступно. Обращение к нему
 * само по себе бросает исключение в приватном окне, поэтому проверяется
 * попыткой, а не условием.
 */
export function browserStorage(): DraftStorage | null {
    try {
        const storage = globalThis.localStorage;

        storage.getItem(DRAFT_STORAGE_KEY);

        return storage;
    } catch {
        return null;
    }
}
