import { FolderOpen } from '@lucide/vue';
import { h } from 'vue';
import type { EditorContext, EditorPlugin, PluginTeardown } from '../../core/plugins';
import type { EditorProject, ProjectsAdapter } from './adapter';
import type { Defer } from './autosave';
import ProjectsPanel from './ProjectsPanel.vue';
import ProjectsOverlay from './ProjectsOverlay.vue';
import { createProjectsSession } from './session';
import type { ImagePluginOptions } from '../image';
import { DEFAULT_ACCEPTED_TYPES, DEFAULT_MAX_BYTES } from '../image/files';
import { prepareImageDocument, imageProjectName } from './image-import';

/** Настройки плагина проектов. */
export interface ProjectsPluginOptions {
    /**
     * Операции проектов. Настройка обязательная: иначе у вкладки было бы два
     * разных поведения в зависимости от наличия сервера.
     */
    readonly adapter: ProjectsAdapter;
    /** Загрузка исходного изображения через общую галерею. */
    readonly imageImport?: ImagePluginOptions;
    /**
     * Имя проекта, который нужно завести из документа, с которым смонтирован
     * редактор. Задано — редактор начинает работу в новом проекте, не задано —
     * открывает самую свежую работу пользователя.
     */
    readonly newProjectName?: string;
    /** Имя проекта, который заводит первое изменение пустого холста. */
    readonly untitledName?: string;
    /** Через сколько после последнего действия уходит отправка. */
    readonly autosaveDelayMs?: number;
    /** Чем откладывается отправка. Подменяется в тестах. */
    readonly defer?: Defer;
    /** Место вкладки в ленте. */
    readonly order?: number;
}

/**
 * Проекты пользователя: список сохранённых работ, переход между ними
 * и сохранение текущей сцены на сервере без нажатия «Сохранить».
 *
 * Сцену держит сервер, а не браузер: она переживает перезаход и видна
 * владельцу на любом устройстве. Локальное хранилище документа остаётся
 * возможностью самого пакета для встраивания без сервера, и вместе
 * с проектами его не включают — иначе одна сцена лежала бы в двух местах
 * сразу.
 */
export function projectsPlugin(options: ProjectsPluginOptions): EditorPlugin {
    return {
        id: 'projects',
        setup(context: EditorContext): PluginTeardown {
            const session = createProjectsSession({
                context,
                adapter: options.adapter,
                newProjectName: options.newProjectName,
                untitledName: options.untitledName,
                autosaveDelayMs: options.autosaveDelayMs,
                defer: options.defer,
            });

            const stopLeaving = watchLeaving(() => {
                void session.flush(true);
            });
            const stopDestroying = context.on('editor:destroyed', () => {
                void session.flush(true);
            });

            context.registerOverlay(() =>
                h(ProjectsOverlay, {
                    state: session.state,
                    onCreate: (name: string) => session.create(name),
                }),
            );

            context.registerPanelTab({
                id: 'projects',
                title: 'Проекты',
                icon: FolderOpen,
                order: options.order ?? 1,
                panel: () =>
                    h(ProjectsPanel, {
                        adapter: options.adapter,
                        state: session.state,
                        onOpen: (project: EditorProject) => session.open(project),
                        acceptedTypes: options.imageImport?.acceptedTypes ?? DEFAULT_ACCEPTED_TYPES,
                        onImage:
                            options.imageImport === undefined
                                ? undefined
                                : (file: File) =>
                                      session.createFromDocument(imageProjectName(file.name), () =>
                                          prepareImageDocument(
                                              context,
                                              options.imageImport!.adapter,
                                              file,
                                              {
                                                  acceptedTypes:
                                                      options.imageImport?.acceptedTypes ??
                                                      DEFAULT_ACCEPTED_TYPES,
                                                  maxBytes:
                                                      options.imageImport?.maxBytes ??
                                                      DEFAULT_MAX_BYTES,
                                              },
                                          ),
                                      ),
                        onNew: () => {
                            session.state.isCreateOpen.value = true;
                        },
                        onRename: (project: EditorProject, name: string) =>
                            session.rename(project, name),
                        onDelete: (project: EditorProject) => session.remove(project),
                    }),
            });

            void session.start();

            return () => {
                stopLeaving();
                stopDestroying();
                session.dispose();
            };
        },
    };
}

/**
 * Уход со страницы и скрытие вкладки браузера отправляют документ не дожидаясь
 * срока: иначе последние две секунды работы остались бы только в памяти
 * закрываемой вкладки. Признак ухода доходит до хранилища: обычный запрос
 * браузер обрывает вместе с уничтожением документа страницы.
 */
function watchLeaving(flush: () => void): () => void {
    const page: Document | undefined = globalThis.document;
    const view: Window | undefined = globalThis.window;

    if (page === undefined || view === undefined) {
        return () => undefined;
    }

    const onVisibilityChange = (): void => {
        if (page.visibilityState === 'hidden') {
            flush();
        }
    };

    page.addEventListener('visibilitychange', onVisibilityChange);
    view.addEventListener('pagehide', flush);

    return () => {
        page.removeEventListener('visibilitychange', onVisibilityChange);
        view.removeEventListener('pagehide', flush);
    };
}

export type {
    EditorProject,
    ProjectDocument,
    ProjectPage,
    ProjectSaved,
    ProjectsAdapter,
} from './adapter';
export type { Autosave, AutosaveOptions, Defer, ProjectSaveState } from './autosave';
export { DEFAULT_AUTOSAVE_DELAY_MS, createAutosave } from './autosave';
export {
    PROJECTS_QUERY_ROOT,
    flattenProjectPages,
    freshestProject,
    projectsPageQuery,
    projectsQueryKey,
    refreshProjects,
} from './queries';
export type { ProjectsSession, ProjectsSessionOptions } from './session';
export { UNTITLED_PROJECT_NAME, createProjectsSession } from './session';
export type { ProjectsState } from './state';
export { PROJECT_SAVE_LABELS, createProjectsState, formatUpdatedAt } from './state';
