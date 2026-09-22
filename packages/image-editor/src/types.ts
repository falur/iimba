import type { EditorDocument } from './core/document';
import type { DraftStorage } from './core/draft';
import type { EditorEventHandler, EditorEventMap } from './core/events';
import type { EditorPlugin } from './core/plugins';
import type { ExportOptions } from './renderer/scene-renderer';

/**
 * Настройки монтирования редактора. Состав плагинов — единственное, что
 * включает и выключает возможности: ядро о плагинах не знает.
 */
export interface CreateEditorOptions {
    /** Плагины редактора в порядке установки. */
    readonly plugins?: readonly EditorPlugin[];
    /**
     * Документ, с которого начинается работа. Он всегда начинает новый
     * документ: черновик прошлого захода в этом случае не предлагается.
     */
    readonly document?: EditorDocument;
    /** Ключ черновика в хранилище браузера. */
    readonly draftKey?: string;
    /**
     * Хранилище черновика. По умолчанию — хранилище браузера, `null` —
     * работа без черновика.
     */
    readonly draftStorage?: DraftStorage | null;
}

/**
 * Управление смонтированным редактором: получить и заменить документ,
 * экспортировать, развернуть на весь экран, подписаться на события, уничтожить.
 */
export interface EditorHandle {
    /** Текущий документ сцены. */
    getDocument(): EditorDocument;
    /** Заменить документ целиком. История начинается заново. */
    setDocument(document: EditorDocument): void;
    /** Снять холст в файл без служебного слоя и выделения. */
    exportImage(options?: ExportOptions): Promise<Blob>;
    /** Развернуть редактор на весь экран или вернуть его обратно. */
    toggleFullscreen(): Promise<void>;
    /** Подписаться на событие редактора. Возвращает способ отписаться. */
    on<K extends keyof EditorEventMap>(event: K, handler: EditorEventHandler<K>): () => void;
    /**
     * Размонтировать редактор, снять вклад каждого плагина и освободить
     * контейнер. Повторный вызов ничего не делает: уничтоженный редактор
     * уже ничем не владеет.
     */
    destroy(): void;
}
