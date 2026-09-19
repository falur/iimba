import { removeObject } from '../core/commands';
import type { DocumentStore } from '../stores/document-store';
import type { SelectionStore } from '../stores/selection-store';

export interface DeleteShortcutInput {
    key: string;
    platform: string;
    isEditing: boolean;
    defaultPrevented: boolean;
    isComposing: boolean;
    repeat: boolean;
    altKey: boolean;
    ctrlKey: boolean;
    metaKey: boolean;
    shiftKey: boolean;
}

export function removeSelectedLayers(document: DocumentStore, selection: SelectionStore): void {
    document.transaction(() => {
        for (const id of [...selection.selectedIds]) {
            document.apply((value) => removeObject(value, id));
        }
    });
    selection.clear();
}

export function handleDeleteShortcut(
    input: DeleteShortcutInput,
    document: DocumentStore,
    selection: SelectionStore,
): boolean {
    const deleteKey = /mac/i.test(input.platform) ? 'Backspace' : 'Delete';

    if (
        input.key !== deleteKey ||
        input.isEditing ||
        input.defaultPrevented ||
        input.isComposing ||
        input.repeat ||
        input.altKey ||
        input.ctrlKey ||
        input.metaKey ||
        input.shiftKey ||
        !selection.hasSelection
    ) {
        return false;
    }

    removeSelectedLayers(document, selection);

    return true;
}

export function handleHistoryShortcut(
    input: DeleteShortcutInput & { code?: string },
    document: DocumentStore,
): boolean {
    if (input.isEditing || input.defaultPrevented || input.isComposing || input.altKey)
        return false;
    const mac = /mac/i.test(input.platform);
    if (mac ? !input.metaKey || input.ctrlKey : !input.ctrlKey || input.metaKey) return false;
    const z = input.code === 'KeyZ' || input.key.toLowerCase() === 'z';
    const y = input.code === 'KeyY' || input.key.toLowerCase() === 'y';
    if (z && !input.shiftKey) document.undo();
    else if ((z && input.shiftKey) || (!mac && y && !input.shiftKey)) document.redo();
    else return false;
    return true;
}
