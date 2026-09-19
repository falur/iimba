import type { QueryClient } from '@tanstack/vue-query';
import type { InjectionKey, Ref, ShallowRef } from 'vue';
import type { EditorDocument } from './core/document';
import type { DraftStorage } from './core/draft';
import type { EditorStores, PluginRegistry } from './core/plugins';
import type { SceneRenderer } from './renderer/scene-renderer';

/**
 * Всё, что нужно оболочке и плагинам внутри одного смонтированного редактора.
 * Компоненты получают его внедрением, поэтому два редактора на одной странице
 * не делят ни рендерер, ни сообщения, ни черновик.
 */
export interface EditorSession {
    readonly stores: EditorStores;
    readonly registry: PluginRegistry;
    readonly queryClient: QueryClient;
    /** Рендерер сцены; `null`, пока холст не смонтирован. */
    readonly renderer: ShallowRef<SceneRenderer | null>;
    /** Хранилище черновика; `null` — браузер его не даёт. */
    readonly draftStorage: DraftStorage | null;
    /** Черновик прошлого захода; `null` — продолжать нечего. */
    readonly pendingDraft: Ref<EditorDocument | null>;
    /** Сообщения пользователю: отброшенные объекты, отказы плагинов, ошибки сети. */
    readonly messages: Ref<string[]>;
    /** Элемент, который разворачивается на весь экран. */
    readonly fullscreenTarget: ShallowRef<HTMLElement | null>;
    readonly isFullscreen: Ref<boolean>;
    readonly activePanelTab: Ref<string | null>;
    notify(message: string): void;
    dismissMessage(index: number): void;
    toggleFullscreen(): Promise<void>;
    /** Продолжить черновик прошлого захода. */
    continueDraft(): void;
    /** Начать заново и забыть черновик. */
    startFresh(): void;
}

/** Ключ, которым компоненты редактора получают его сеанс. */
export const editorSessionKey: InjectionKey<EditorSession> = Symbol('iimba-image-editor-session');
