/**
 * Проекты пользователя приходят в плагин снаружи. Плагин сам в сеть не ходит
 * и адресов приложения не знает: он вызывает операции этого объекта. Поэтому
 * та же вкладка работает и с заглушкой в песочнице, и с другим хранилищем
 * работ.
 */

/** Строка проекта в списке: документа сцены в ней нет. */
export interface EditorProject {
    readonly id: number;
    readonly name: string;
    /** Дата изменения; `null` — хранилище её не назвало. */
    readonly updatedAt: string | null;
}

/** Страница списка проектов, свежие по дате изменения сверху. */
export interface ProjectPage {
    readonly projects: readonly EditorProject[];
    /** Курсор следующей страницы; `null` — конец списка. */
    readonly nextCursor: string | null;
}

/** Открываемый проект: строка списка вместе с документом сцены. */
export interface ProjectDocument extends EditorProject {
    /** Документ сцены строкой JSON: разбирает его редактор, а не хранилище. */
    readonly document: string;
}

/** Итог сохранения документа: новая дата изменения проекта. */
export interface ProjectSaved {
    readonly updatedAt: string | null;
}

/** Операции проектов, которые плагину передают снаружи. */
export interface ProjectsAdapter {
    /** Страница списка проектов по курсору; пустой курсор читает первую. */
    listProjects(cursor: string | null): Promise<ProjectPage>;
    /** Завести проект с именем и готовым документом сцены. */
    createProject(name: string, document: string): Promise<EditorProject>;
    /** Прочитать проект целиком вместе с документом. */
    readProject(id: number): Promise<ProjectDocument>;
    /**
     * Сохранить документ проекта. Поднятый признак означает уход со страницы:
     * такую отправку хранилище обязано вести запросом, переживающим
     * уничтожение документа страницы, иначе последняя работа до сервера
     * не дойдёт.
     */
    saveDocument(id: number, document: string, isLeavingPage: boolean): Promise<ProjectSaved>;
    /** Переименовать проект. */
    renameProject(id: number, name: string): Promise<EditorProject>;
    /** Удалить проект. */
    deleteProject(id: number): Promise<void>;
}
