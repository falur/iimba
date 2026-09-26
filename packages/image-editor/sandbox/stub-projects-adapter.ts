import type {
    EditorProject,
    ProjectDocument,
    ProjectPage,
    ProjectSaved,
    ProjectsAdapter,
} from '../src/index';

/** Сколько проектов отдаётся одной страницей. */
const PER_PAGE = 3;

/** Пустой документ сцены в сохранённом виде: с него начинается проект. */
const EMPTY_DOCUMENT =
    '{"version":1,"canvas":{"width":1024,"height":1024,"background":"#ffffff"},"objects":[]}';

/**
 * Заглушка проектов для песочницы: она ведёт тот же путь, что и настоящий
 * контур, — страницы по курсору, заведение, чтение, сохранение документа,
 * переименование и удаление. Ни сети, ни приложения здесь нет.
 */
export function stubProjectsAdapter(): ProjectsAdapter {
    let nextId = 3;
    let documents = new Map<number, string>([
        [2, EMPTY_DOCUMENT],
        [1, EMPTY_DOCUMENT],
    ]);
    let projects: EditorProject[] = [
        { id: 2, name: 'Афиша концерта', updatedAt: '2026-09-20T12:00:00Z' },
        { id: 1, name: 'Обложка', updatedAt: '2026-09-19T09:30:00Z' },
    ];

    const touch = (id: number): ProjectSaved => {
        const updatedAt = new Date().toISOString();

        projects = projects
            .map((project) => (project.id === id ? { ...project, updatedAt } : project))
            .sort(byFreshest);

        return { updatedAt };
    };

    return {
        listProjects: (cursor) => {
            const offset = cursor === null ? 0 : Number(cursor);
            const next = offset + PER_PAGE;

            return delay<ProjectPage>({
                projects: projects.slice(offset, next),
                nextCursor: next < projects.length ? String(next) : null,
            });
        },
        createProject: (name, document) => {
            const created: EditorProject = {
                id: nextId++,
                name,
                updatedAt: new Date().toISOString(),
            };

            documents.set(created.id, document);
            projects = [created, ...projects];

            return delay<EditorProject>(created);
        },
        readProject: (id) => {
            const project = projects.find((candidate) => candidate.id === id);

            if (project === undefined) {
                return Promise.reject(new Error('Проект не найден.'));
            }

            return delay<ProjectDocument>({
                ...project,
                document: documents.get(id) ?? EMPTY_DOCUMENT,
            });
        },
        saveDocument: (id, document) => {
            documents.set(id, document);

            return delay<ProjectSaved>(touch(id));
        },
        renameProject: (id, name) => {
            projects = projects.map((project) =>
                project.id === id ? { ...project, name } : project,
            );

            const renamed = projects.find((project) => project.id === id);

            if (renamed === undefined) {
                return Promise.reject(new Error('Проект не найден.'));
            }

            return delay<EditorProject>(renamed);
        },
        deleteProject: (id) => {
            projects = projects.filter((project) => project.id !== id);
            documents.delete(id);

            return delay<void>(undefined);
        },
    };
}

function byFreshest(left: EditorProject, right: EditorProject): number {
    return (right.updatedAt ?? '').localeCompare(left.updatedAt ?? '');
}

/** Заглушка отвечает не мгновенно: иначе состояния ожидания не увидеть. */
function delay<T>(value: T, ms = 250): Promise<T> {
    return new Promise((resolve) => {
        setTimeout(() => resolve(value), ms);
    });
}
