import type { EditorDocument } from '../../core/document';
import { createEmptyDocument } from '../../core/document';
import type { EditorContext } from '../../core/plugins';
import { failureReason } from '../image/failure';
import type { EditorProject, ProjectsAdapter } from './adapter';
import type { Defer } from './autosave';
import { createAutosave } from './autosave';
import { freshestProject, refreshProjects } from './queries';
import type { ProjectsState } from './state';
import { createProjectsState } from './state';

/** Имя проекта, который заводит первое изменение пустого холста. */
export const UNTITLED_PROJECT_NAME = 'Без названия';

/** Из чего собирается работа с проектами. */
export interface ProjectsSessionOptions {
    /** Точки расширения редактора, в котором идёт работа. */
    readonly context: EditorContext;
    readonly adapter: ProjectsAdapter;
    /**
     * Имя проекта, который нужно завести из документа, с которым смонтирован
     * редактор. Задано — работа начинается в новом проекте, не задано —
     * открывается самая свежая работа пользователя.
     */
    readonly newProjectName?: string;
    /** Имя проекта, который заводит первое изменение пустого холста. */
    readonly untitledName?: string;
    /** Через сколько после последнего действия уходит отправка. */
    readonly autosaveDelayMs?: number;
    /** Чем откладывается отправка. Подменяется в тестах: часов у логики нет. */
    readonly defer?: Defer;
}

/**
 * Работа с проектами: какой проект текущий, когда его документ уходит
 * на сервер и что происходит при переходе, создании, переименовании
 * и удалении. Ни DOM, ни Vue-компонентов здесь нет — панель только вызывает
 * эти операции и показывает состояние.
 */
export interface ProjectsSession {
    readonly state: ProjectsState;
    /** Открыть то, с чего начинается работа при открытии редактора. */
    start(): Promise<void>;
    /** Поставить в редактор документ выбранного проекта. */
    open(project: EditorProject): Promise<void>;
    /** Начать новую работу с этим именем на пустом холсте. */
    create(name: string): Promise<void>;
    /** Подготовить документ до смены проекта; отказ оставляет текущую работу на холсте. */
    createFromDocument(name: string, prepare: () => Promise<EditorDocument | null>): Promise<void>;
    rename(project: EditorProject, name: string): Promise<void>;
    remove(project: EditorProject): Promise<void>;
    /**
     * Отправить документ не дожидаясь срока и дождаться исхода. Поднятый
     * признак означает уход со страницы и доходит до адаптера.
     */
    flush(isLeavingPage?: boolean): Promise<void>;
    /** Снять слушателей и отложенную отправку: редактор уничтожается. */
    dispose(): void;
}

/**
 * Завести работу с проектами поверх смонтированного редактора. Слушатель
 * изменений документа ставится сразу, а первую работу открывает `start()`:
 * так порядок открытия виден на месте вызова, а не прячется в конструкторе.
 */
export function createProjectsSession(options: ProjectsSessionOptions): ProjectsSession {
    const { context, adapter } = options;
    const state = createProjectsState();
    const untitledName = options.untitledName ?? UNTITLED_PROJECT_NAME;

    /** Идёт замена документа самой работой с проектами: это не действие пользователя. */
    let isReplacingDocument = false;

    /** Сколько операций выполняется прямо сейчас. */
    let runningOperations = 0;
    let loadingOperations = 0;

    /**
     * Номер последней заявки на холст. Операции идут одновременно: список
     * приходит быстро, и человек выбирает работу, пока вход ещё дочитывает
     * документ самой свежей. Прочитанный документ более ранней заявки молча
     * вытеснил бы выбор пользователя, поэтому перед заменой документа заявка
     * сверяет свой номер с этим.
     */
    let latestCanvasClaim = 0;

    /**
     * Изменение, пришедшее во время операции: его разбирают после неё. Живёт
     * отметка ровно столько, сколько живёт холст, на котором это изменение
     * сделано: заменили документ — разбирать нечего, и отметка снимается
     * вместе с содержимым.
     */
    let hasMissedChange = false;

    /**
     * На холсте есть работа, у которой проекта ещё нет. Так бывает, пока
     * первая работа пользователя идёт с сервера и пока список не прочитан
     * заново: холст всё это время рабочий. Без проекта такую работу некуда
     * отправить, поэтому перед заменой документа ей заводят свой проект.
     */
    let hasUnadoptedWork = false;

    /**
     * Заведение проекта из холста, которое идёт прямо сейчас. Работа на холсте
     * у всех, кому этот проект нужен, одна и та же, поэтому второе заведение
     * поставило бы рядом её пустого двойника: тот, кто пришёл позже,
     * дожидается уже начатого.
     */
    let runningAdoption: Promise<void> | null = null;

    /**
     * Список проектов не пришёл. Без этого флага «проектов нет» и «список
     * не пришёл» неотличимы, а решать по ним нужно разное: в первом случае
     * работа начинается новым проектом, во втором — работа у пользователя
     * уже есть, и заводить рядом с ней второй проект нельзя.
     */
    let hasFailedListing = false;

    /** Об этой череде неудачных чтений списка уже сказано: второй раз не говорят. */
    let hasReportedListingFailure = false;

    const serialized = (document: EditorDocument): string =>
        JSON.stringify(context.serializeDocument(document));

    const autosave = createAutosave({
        delayMs: options.autosaveDelayMs,
        defer: options.defer,
        onStateChange: (next) => {
            state.saveState.value = next;
        },
        onFailure: (error) => {
            context.notify(
                failureReason(error, 'Работа не сохранена: отправка не дошла до сервера.'),
            );
        },
        send: async (isLeavingPage): Promise<void> => {
            const current = state.current.value;

            if (current === null) {
                return;
            }

            const saved = await adapter.saveDocument(
                current.id,
                serialized(context.document.document),
                isLeavingPage,
            );

            const kept = state.current.value;

            if (kept !== null && kept.id === current.id) {
                state.current.value = { ...kept, updatedAt: saved.updatedAt };
            }
        },
    });

    /**
     * Выполнить операцию. Изменение, пришедшее пока она идёт, не теряется:
     * его разбирают, когда операция закончилась и текущий проект уже известен.
     */
    async function operate(action: () => Promise<void>, showLoading = false): Promise<void> {
        runningOperations += 1;
        if (showLoading) loadingOperations += 1;
        state.isLoading.value = loadingOperations > 0;

        try {
            await action();
        } finally {
            runningOperations -= 1;
            if (showLoading) loadingOperations -= 1;
            state.isLoading.value = loadingOperations > 0;

            if (runningOperations === 0 && hasMissedChange) {
                hasMissedChange = false;
                takeChange();
            }
        }
    }

    /**
     * Заявить холст за собой. Заявку берёт только то, что холстом
     * распоряжается: вход, переход, заведение проекта и удаление текущего.
     * Переименование и удаление не текущего проекта холста не касаются,
     * заявки не берут и чужого открытия не отменяют. Заявка берётся в начале
     * работы, а не перед самой заменой документа: холст достаётся не тому,
     * кто первым дошёл до замены, а тому, чьё распоряжение человек отдал
     * последним.
     */
    function claimCanvas(): number {
        latestCanvasClaim += 1;

        return latestCanvasClaim;
    }

    /**
     * После этой заявки холст заявили заново. Значит, им уже распорядились
     * позже, и результат этой операции применять поздно.
     */
    function isSuperseded(claim: number): boolean {
        return claim !== latestCanvasClaim;
    }

    /** Завершённое действие пользователя: в проект его уносит отправка. */
    function takeChange(): void {
        // Работе без текущего проекта отправка некуда: её запоминают здесь,
        // пока проект не завёлся, — иначе замена документа унесла бы её молча.
        if (state.current.value === null) {
            hasUnadoptedWork = true;
        }

        if (runningOperations > 0) {
            hasMissedChange = true;

            return;
        }

        if (state.current.value === null) {
            void operate(() =>
                hasFailedListing ? resumeWork() : adoptDocument(untitledName, claimCanvas()),
            );

            return;
        }

        autosave.markChanged();
    }

    /**
     * Первое изменение после неудачной загрузки списка на входе. Заведённый
     * вслепую «Без названия» встал бы рядом с нетронутой работой пользователя,
     * и дальше он рисовал бы не в ней, поэтому список читается заново и только
     * после него решается, открывать самую свежую работу или заводить новую.
     * Список не пришёл и во второй раз — не заводится ничего: решение ждёт
     * следующего изменения.
     */
    async function resumeWork(): Promise<void> {
        const claim = claimCanvas();
        const freshest = await nextProject();

        if (freshest !== null) {
            await openProject(freshest, claim);

            return;
        }

        if (!hasFailedListing) {
            await adoptDocument(untitledName, claim);
        }
    }

    function replaceDocument(document: EditorDocument): void {
        // Прежнего содержимого холста после замены нет, а с ним нет ни работы,
        // которой ещё не завели проекта, ни отметки об изменении, сделанном
        // во время операции: обе говорят про то самое содержимое, и пережить
        // его они не могут — разбирать после операции уже нечего.
        hasUnadoptedWork = false;
        hasMissedChange = false;
        isReplacingDocument = true;

        try {
            context.document.setDocument(document);
        } finally {
            isReplacingDocument = false;
        }
    }

    /**
     * Завести проект из документа, с которым редактор работает сейчас. Уже
     * начатое заведение доводится одно на всех: холст у них общий, и второй
     * проект встал бы в списке пустым двойником первого.
     */
    function adoptDocument(name: string, claim: number): Promise<void> {
        runningAdoption ??= runAdoption(name, claim).finally(() => {
            runningAdoption = null;
        });

        return runningAdoption;
    }

    async function runAdoption(name: string, claim: number): Promise<void> {
        const source = context.document.document;

        try {
            const created = await adapter.createProject(name, serialized(source));

            // Пока проект заводился, холстом распорядились позже: работа в нём
            // сохранена, но текущим он уже не становится. Иначе он молча встал бы
            // поверх выбора пользователя, и всё, что человек рисует дальше,
            // уходило бы не в ту работу, которую он открыл.
            if (!isSuperseded(claim)) {
                autosave.reset();
                hasUnadoptedWork = false;
                state.current.value = created;

                // Пока проект заводился, работу продолжали: она уходит отправкой.
                if (context.document.document !== source) {
                    autosave.markChanged();
                }
            }

            await refreshProjects(context);
        } catch (error) {
            context.notify(
                failureReason(error, 'Проект не заведён: работа осталась несохранённой.'),
            );
        }
    }

    async function openProject(project: EditorProject, claim: number): Promise<void> {
        // Уход с проекта досохраняет его: отложенная отправка пришлась бы уже
        // на сменившийся документ.
        await autosave.flush();

        let opened;

        try {
            opened = await adapter.readProject(project.id);
        } catch (error) {
            context.notify(failureReason(error, `Проект «${project.name}» открыть не удалось.`));

            return;
        }

        // Пока документ шёл, пользователь успел распорядиться холстом сам:
        // выбрал другую работу или завёл новую. Его операция началась позже,
        // и пришедший документ отбрасывается, а не встаёт поверх его выбора.
        if (isSuperseded(claim)) {
            return;
        }

        const parsed = context.parseDocument(readJson(opened.document));

        for (const warning of parsed.warnings) {
            context.notify(warning);
        }

        if (parsed.document === null) {
            return;
        }

        // Пока документ приходил, работу продолжали: замена документа стёрла бы
        // её без единого слова. Прежний проект её досохраняет, а на входе, где
        // прежнего проекта ещё нет, отправлять её некуда — такая работа сама
        // становится проектом, как и любое первое изменение пустого холста.
        if (hasMissedChange || hasUnadoptedWork) {
            hasMissedChange = false;

            if (state.current.value === null) {
                await adoptDocument(untitledName, claim);
            } else {
                autosave.markChanged();
            }

            await autosave.flush();
        }

        // Досохранение и заведение проекта тоже ходят на сервер, и за это время
        // холстом могли распорядиться позже: перед самой заменой операция
        // сверяет свой номер ещё раз.
        if (isSuperseded(claim)) {
            return;
        }

        autosave.reset();
        replaceDocument(parsed.document);
        state.current.value = { id: opened.id, name: opened.name, updatedAt: opened.updatedAt };
    }

    async function createProject(name: string, claim: number): Promise<void> {
        await autosave.flush();

        const empty = createEmptyDocument();

        let created: EditorProject;

        try {
            created = await adapter.createProject(name, serialized(empty));
        } catch (error) {
            context.notify(failureReason(error, 'Новый проект завести не удалось.'));

            return;
        }

        if (isSuperseded(claim)) {
            return;
        }

        autosave.reset();
        replaceDocument(empty);
        state.current.value = created;

        await refreshProjects(context);
    }

    async function importProject(
        name: string,
        prepare: () => Promise<EditorDocument | null>,
        claim: number,
    ): Promise<void> {
        try {
            const document = await prepare();
            if (document === null || isSuperseded(claim)) return;

            // Изменения за время загрузки относятся к прежней работе.
            if (hasUnadoptedWork) {
                await adoptDocument(untitledName, claim);
                if (hasUnadoptedWork) return;
            }
            if (hasMissedChange) {
                hasMissedChange = false;
                autosave.markChanged();
            }
            await autosave.flush();
            if (autosave.hasPendingChanges() || isSuperseded(claim)) return;

            const previous = context.document.document;
            const created = await adapter.createProject(name, serialized(document));
            // Рисование и переходы, сделанные во время отправки, не стираем.
            if (!isSuperseded(claim) && context.document.document === previous) {
                autosave.reset();
                replaceDocument(document);
                state.current.value = created;
                state.isCreateOpen.value = false;
            }
            await refreshProjects(context);
        } catch (error) {
            context.notify(failureReason(error, 'Проект из изображения создать не удалось.'));
        }
    }

    async function renameProject(project: EditorProject, name: string): Promise<void> {
        try {
            const renamed = await adapter.renameProject(project.id, name);

            if (state.current.value?.id === project.id) {
                state.current.value = renamed;
            }

            await refreshProjects(context);
        } catch (error) {
            context.notify(
                failureReason(error, `Проект «${project.name}» переименовать не удалось.`),
            );
        }
    }

    /**
     * Удалить проект. Удаление текущего открывает следующий по свежести,
     * а когда проектов не осталось — пустой холст без текущего проекта.
     */
    async function removeProject(project: EditorProject): Promise<void> {
        const isCurrent = state.current.value?.id === project.id;

        // Удаление не текущего проекта холстом не распоряжается: заявки оно
        // не берёт и чужого открытия не отменяет.
        const claim = isCurrent ? claimCanvas() : null;

        if (isCurrent) {
            // Отложенная отправка удалённого проекта пришлась бы уже на пустое
            // место, поэтому сначала она уходит целиком.
            await autosave.flush();
        }

        try {
            await adapter.deleteProject(project.id);
        } catch (error) {
            context.notify(failureReason(error, `Проект «${project.name}» удалить не удалось.`));

            return;
        }

        await refreshProjects(context);

        // Удалён не текущий проект — холст его не касается. А если пока удаление
        // шло, холстом распорядились позже, то сброс текущего проекта и пустой
        // холст встали бы поверх нового выбора.
        if (claim === null || isSuperseded(claim)) {
            return;
        }

        autosave.reset();
        state.current.value = null;

        // Удалённая работа уходит с холста сразу, а не когда придёт следующая:
        // проекта у неё больше нет, и всё, что человек дорисовал, пока удаление
        // шло, он удалить и просил. Останься она на холсте — работой без
        // проекта ей завели бы свой, и удалённое вернулось бы в список
        // под именем «Без названия».
        replaceDocument(createEmptyDocument());

        const next = await nextProject();

        if (next === null) {
            return;
        }

        await openProject(next, claim);
    }

    /**
     * Самая свежая работа пользователя; `null` — проектов нет либо список
     * не пришёл. Различает эти два исхода флаг `hasFailedListing`.
     */
    async function nextProject(): Promise<EditorProject | null> {
        try {
            const freshest = await freshestProject(adapter);

            hasFailedListing = false;
            hasReportedListingFailure = false;

            return freshest;
        } catch (error) {
            hasFailedListing = true;

            // Список перечитывается на каждое действие, и при неработающей сети
            // одно и то же сообщение выросло бы в стопку поверх холста.
            if (!hasReportedListingFailure) {
                hasReportedListingFailure = true;
                context.notify(failureReason(error, 'Проекты не загрузились.'));
            }

            return null;
        }
    }

    async function startWork(): Promise<void> {
        const claim = claimCanvas();
        const newProjectName = options.newProjectName;

        if (newProjectName !== undefined && newProjectName !== '') {
            await adoptDocument(newProjectName, claim);

            return;
        }

        const freshest = await nextProject();

        if (freshest !== null) {
            await openProject(freshest, claim);
        } else if (!hasFailedListing && !isSuperseded(claim)) {
            state.isCreateOpen.value = true;
        }
    }

    const stopChanges = context.on('document:changed', () => {
        // Замена документа самой работой с проектами и снимок посреди действия
        // работой пользователя не являются: в историю и в проект попадает
        // только завершённое действие.
        if (isReplacingDocument || context.document.core.isTransactionOpen) {
            return;
        }

        takeChange();
    });

    return {
        state,
        start: () => operate(startWork, true),
        open: (project) => operate(() => openProject(project, claimCanvas()), true),
        create: (name) => operate(() => createProject(name, claimCanvas()), true),
        createFromDocument: (name, prepare) =>
            operate(() => importProject(name, prepare, claimCanvas()), true),
        rename: (project, name) => operate(() => renameProject(project, name)),
        remove: (project) => operate(() => removeProject(project)),
        flush: (isLeavingPage) => autosave.flush(isLeavingPage),
        dispose(): void {
            stopChanges();
            autosave.dispose();
        },
    };
}

/**
 * Сохранённый документ в разобранном виде. Испорченное значение разбирать
 * нечем: дальше его отбрасывает сам разбор документа с причиной словами.
 */
function readJson(raw: string): unknown {
    try {
        return JSON.parse(raw);
    } catch {
        return null;
    }
}
