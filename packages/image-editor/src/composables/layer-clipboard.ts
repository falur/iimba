import type { SceneObject } from '../core/document';
import type { DocumentStore } from '../stores/document-store';
import type { SelectionStore } from '../stores/selection-store';
import type { DeleteShortcutInput } from './editor-shortcuts';

/** Буфер слоёв принадлежит одному экземпляру редактора. */
export class LayerClipboard {
    private objects: SceneObject[] = [];
    private pasteCount = 0;

    public handle(
        input: DeleteShortcutInput & { code?: string },
        document: DocumentStore,
        selection: SelectionStore,
    ): boolean {
        if (
            input.isEditing ||
            input.defaultPrevented ||
            input.isComposing ||
            input.repeat ||
            input.altKey ||
            input.shiftKey
        )
            return false;
        const mac = /mac/i.test(input.platform);
        if (mac ? !input.metaKey || input.ctrlKey : !input.ctrlKey || input.metaKey) return false;
        const copy = input.code === 'KeyC' || input.key.toLowerCase() === 'c';
        const paste = input.code === 'KeyV' || input.key.toLowerCase() === 'v';
        if (copy) {
            const objects = document.document.objects.filter((object) =>
                selection.isSelected(object.id),
            );
            if (objects.length === 0) return false;
            // Документ сериализуем в JSON; это также снимает вложенные Vue Proxy.
            this.objects = JSON.parse(JSON.stringify(objects)) as SceneObject[];
            this.pasteCount = 0;
            return true;
        }
        if (!paste || this.objects.length === 0) return false;
        const offset = ++this.pasteCount * 20;
        const copies = structuredClone(this.objects).map((object) => ({
            ...object,
            id: crypto.randomUUID(),
            x: object.x + offset,
            y: object.y + offset,
        }));
        document.apply((value) => ({ ...value, objects: [...value.objects, ...copies] }));
        selection.select(copies.map((object) => object.id));
        return true;
    }
}
