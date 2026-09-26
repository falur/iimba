import { ref } from 'vue';
import type { Ref } from 'vue';
import type { EditorProject } from './adapter';
import type { ProjectSaveState } from './autosave';

/** Подписи состояний сохранения: их видно в строке текущего проекта. */
export const PROJECT_SAVE_LABELS: Record<ProjectSaveState, string> = {
    saved: 'Сохранено',
    pending: 'Изменено',
    saving: 'Сохраняем…',
    unsaved: 'Не сохранено',
};

/**
 * Текущий проект и состояние его сохранения. Живут они в плагине, а не
 * в панели: переключение разделов ленты панель размонтирует, а работа идёт
 * в проекте и при закрытой вкладке.
 */
export interface ProjectsState {
    /** Текущий проект; `null` — пустой холст, которого ещё не меняли. */
    readonly current: Ref<EditorProject | null>;
    readonly isLoading: Ref<boolean>;
    readonly isCreateOpen: Ref<boolean>;
    readonly saveState: Ref<ProjectSaveState>;
}

/** Состояние вкладки проектов до того, как открылась первая работа. */
export function createProjectsState(): ProjectsState {
    return {
        current: ref<EditorProject | null>(null),
        saveState: ref<ProjectSaveState>('saved'),
        isLoading: ref(false),
        isCreateOpen: ref(false),
    };
}

/** Дата изменения в виде, пригодном для строки списка. */
export function formatUpdatedAt(updatedAt: string | null): string {
    if (updatedAt === null) {
        return '';
    }

    const moment = new Date(updatedAt);

    if (Number.isNaN(moment.getTime())) {
        return '';
    }

    return moment.toLocaleString(undefined, {
        day: '2-digit',
        month: '2-digit',
        year: 'numeric',
        hour: '2-digit',
        minute: '2-digit',
    });
}
