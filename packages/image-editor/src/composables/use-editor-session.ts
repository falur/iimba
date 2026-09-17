import { inject } from 'vue';
import type { EditorSession } from '../session';
import { editorSessionKey } from '../session';

/**
 * Сеанс редактора, внутри которого работает компонент. Вне редактора
 * компонентов пакета не бывает, поэтому отсутствие сеанса — ошибка сборки
 * оболочки, а не случай, который нужно переживать.
 */
export function useEditorSession(): EditorSession {
    const session = inject(editorSessionKey, null);

    if (session === null) {
        throw new Error('Компонент редактора использован вне смонтированного редактора.');
    }

    return session;
}
