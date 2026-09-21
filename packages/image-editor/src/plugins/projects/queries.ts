import type { EditorContext } from '../../core/plugins';
import type { EditorProject, ProjectPage, ProjectsAdapter } from './adapter';

/** Начало ключей запросов плагина: чужих запросов редактора он не задевает. */
export const PROJECTS_QUERY_ROOT = 'image-editor:projects';

/** Ключ постраничного списка проектов. */
export function projectsQueryKey(): readonly unknown[] {
    return [PROJECTS_QUERY_ROOT, 'list'];
}

/**
 * Постраничный запрос списка с догрузкой по курсору. Постраничность курсорная:
 * список пересобирается на каждое сохранение, и номер страницы сдвигал бы уже
 * показанное.
 */
export function projectsPageQuery(adapter: ProjectsAdapter): {
    queryKey: readonly unknown[];
    queryFn: (context: { pageParam: string | null }) => Promise<ProjectPage>;
    initialPageParam: string | null;
    getNextPageParam: (lastPage: ProjectPage) => string | null;
} {
    return {
        queryKey: projectsQueryKey(),
        queryFn: ({ pageParam }) => adapter.listProjects(pageParam),
        initialPageParam: null,
        getNextPageParam: (lastPage) => lastPage.nextCursor,
    };
}

/** Проекты всех загруженных страниц подряд: свежие сверху. */
export function flattenProjectPages(pages: readonly ProjectPage[]): readonly EditorProject[] {
    return pages.flatMap((page) => page.projects);
}

/** Перечитать список: заведённое, переименованное и удалённое видно сразу. */
export function refreshProjects(context: Pick<EditorContext, 'queryClient'>): Promise<void> {
    return context.queryClient.invalidateQueries({ queryKey: projectsQueryKey() });
}

/**
 * Самая свежая работа пользователя; `null` — проектов нет. Именно её открывает
 * вход в редактор: последний открытый проект нигде не запоминается.
 */
export async function freshestProject(adapter: ProjectsAdapter): Promise<EditorProject | null> {
    const page = await adapter.listProjects(null);

    return page.projects[0] ?? null;
}
