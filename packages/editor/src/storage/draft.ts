import type { EditorDocument } from '../core/document.ts';
import type { ExtensionRegistry } from '../core/plugins.ts';
import { deserializeDocument, serializeDocument } from '../core/serialization.ts';

/**
 * Черновик сцены: документ лежит в хранилище браузера и переживает перезагрузку
 * страницы. Ни сервер, ни другое устройство его не видят.
 */
export type DraftStorage = {
    getItem(key: string): string | null;
    setItem(key: string, value: string): void;
    removeItem(key: string): void;
};

/** Ключ черновика по умолчанию. */
export const defaultDraftKey = 'iimba.editor.draft';

/** Прочитанный черновик и то, что при чтении пришлось отбросить. */
export type DraftReadResult = {
    readonly document: EditorDocument | null;
    readonly messages: readonly string[];
};

/**
 * Сохраняет документ черновиком. Недоступное или переполненное хранилище работу
 * не прерывает: черновик — удобство, а не обязательство редактора.
 */
export function writeDraft(
    storage: DraftStorage,
    key: string,
    document: EditorDocument,
    registry: ExtensionRegistry,
): boolean {
    const { serialized } = serializeDocument(document, registry);

    try {
        storage.setItem(key, JSON.stringify(serialized));

        return true;
    } catch {
        return false;
    }
}

/**
 * Читает черновик. `null` в документе означает, что продолжать нечего:
 * черновика нет или он не прочитан — причина приходит сообщением.
 */
export function readDraft(
    storage: DraftStorage,
    key: string,
    registry: ExtensionRegistry,
): DraftReadResult {
    let stored: string | null = null;

    try {
        stored = storage.getItem(key);
    } catch {
        return { document: null, messages: ['Черновик не прочитан: хранилище браузера недоступно'] };
    }

    if (stored === null || stored === '') {
        return { document: null, messages: [] };
    }

    let parsed: unknown;

    try {
        parsed = JSON.parse(stored);
    } catch {
        return { document: null, messages: ['Черновик не прочитан: запись повреждена'] };
    }

    return deserializeDocument(parsed, registry);
}

/** Убирает черновик: так редактор начинает сцену заново. */
export function clearDraft(storage: DraftStorage, key: string): void {
    try {
        storage.removeItem(key);
    } catch {
        // Недоступное хранилище нечего и чистить.
    }
}
