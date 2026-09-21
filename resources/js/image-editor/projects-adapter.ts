import type {
    EditorProject,
    ProjectDocument,
    ProjectPage,
    ProjectSaved,
    ProjectsAdapter,
} from '@iimba/image-editor';
import type { RequestOptions } from './request';
import { createJsonRequest, readArray, readNumber, readString } from './request';

/** Адреса маршрутов проектов. */
export interface ProjectsRoutes {
    readonly projects: string;
    /** Адрес одного проекта: `{project}` заменяется его идентификатором. */
    readonly project: string;
}

/** Адреса проектов по умолчанию. */
export const DEFAULT_PROJECTS_ROUTES: ProjectsRoutes = {
    projects: '/app/image-editor/projects',
    project: '/app/image-editor/projects/{project}',
};

/**
 * Предел тела запроса, переживающего уничтожение страницы, — 64 КиБ: больше
 * браузер с `keepalive` не отправляет и отказывает прямо на вызове. Сцена
 * крупнее уходит обычным запросом: на скрытии вкладки и сворачивании окна
 * страница остаётся живой, и он доходит.
 */
export const KEEPALIVE_BODY_LIMIT_BYTES = 64 * 1024;

/** Из чего собирается адаптер проектов. */
export interface ProjectsAdapterOptions extends RequestOptions {
    readonly routes?: ProjectsRoutes;
}

/**
 * Адаптер проектов поверх JSON-маршрутов приложения. Плагин редактора адресов
 * не знает и в сеть не ходит: сюда приходят только шесть его операций.
 * Документ сцены уходит и приходит строкой — приложение его не разбирает.
 */
export function createProjectsAdapter(options: ProjectsAdapterOptions): ProjectsAdapter {
    const routes = options.routes ?? DEFAULT_PROJECTS_ROUTES;
    const request = createJsonRequest(options);

    const addressOf = (id: number): string => routes.project.replace('{project}', String(id));

    return {
        async listProjects(cursor: string | null): Promise<ProjectPage> {
            const query = cursor === null ? '' : `?cursor=${encodeURIComponent(cursor)}`;
            const payload = await request(`${routes.projects}${query}`);

            return {
                projects: readArray(payload, 'projects').map(readProject),
                nextCursor: readString(payload, 'nextCursor'),
            };
        },

        async createProject(name: string, document: string): Promise<EditorProject> {
            const payload = await request(routes.projects, {
                method: 'POST',
                body: JSON.stringify({ name, document }),
            });

            return readProject(payload);
        },

        async readProject(id: number): Promise<ProjectDocument> {
            const payload = await request(addressOf(id));

            return { ...readProject(payload), document: readString(payload, 'document') ?? '' };
        },

        async saveDocument(
            id: number,
            document: string,
            isLeavingPage: boolean,
        ): Promise<ProjectSaved> {
            const body = JSON.stringify({ document });
            const payload = await request(addressOf(id), {
                method: 'PUT',
                body,
                keepalive: isLeavingPage && fitsKeepalive(body),
            });

            return { updatedAt: readString(payload, 'updatedAt') };
        },

        async renameProject(id: number, name: string): Promise<EditorProject> {
            const payload = await request(addressOf(id), {
                method: 'PATCH',
                body: JSON.stringify({ name }),
            });

            return readProject(payload);
        },

        async deleteProject(id: number): Promise<void> {
            await request(addressOf(id), { method: 'DELETE' });
        },
    };
}

/** Влезает ли тело в предел запроса, переживающего уничтожение страницы. */
function fitsKeepalive(body: string): boolean {
    return new TextEncoder().encode(body).length <= KEEPALIVE_BODY_LIMIT_BYTES;
}

/** Строка проекта из ответа маршрута. */
function readProject(payload: unknown): EditorProject {
    return {
        id: readNumber(payload, 'id'),
        name: readString(payload, 'name') ?? '',
        updatedAt: readString(payload, 'updatedAt'),
    };
}
