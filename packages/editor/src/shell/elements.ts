/**
 * Мелкие сборщики разметки. Оформление — только утилиты Tailwind: собственных классов,
 * правил и селекторов у пакета нет, как и у приложения.
 */

export type ElementOptions = {
    readonly className?: string;
    readonly text?: string;
    readonly title?: string;
    readonly type?: string;
};

export function element<TTag extends keyof HTMLElementTagNameMap>(
    tag: TTag,
    options: ElementOptions = {},
): HTMLElementTagNameMap[TTag] {
    const node = document.createElement(tag);

    if (options.className !== undefined) {
        node.className = options.className;
    }

    if (options.text !== undefined) {
        node.textContent = options.text;
    }

    if (options.title !== undefined) {
        node.title = options.title;
    }

    if (options.type !== undefined) {
        node.setAttribute('type', options.type);
    }

    return node;
}

const buttonClasses =
    'inline-flex shrink-0 items-center gap-1 rounded-md border border-slate-600 bg-slate-700 px-2 py-1 text-sm text-slate-100 transition hover:bg-slate-600 focus:outline-none focus-visible:ring-2 focus-visible:ring-indigo-400 disabled:cursor-not-allowed disabled:opacity-40';

/** Кнопка тулбара и панелей: одна форма на весь редактор. */
export function button(label: string, onClick: () => void, title = label): HTMLButtonElement {
    const node = element('button', { className: buttonClasses, text: label, title, type: 'button' });

    node.addEventListener('click', onClick);

    return node;
}

/** Переключатель вкладки: подсвечивается, когда вкладка выбрана. */
export function tab(label: string, isActive: boolean, onClick: () => void): HTMLButtonElement {
    const node = element('button', {
        className: `shrink-0 border-b-2 px-3 py-2 text-sm transition ${
            isActive
                ? 'border-indigo-400 text-slate-50'
                : 'border-transparent text-slate-400 hover:text-slate-200'
        }`,
        text: label,
        type: 'button',
    });

    node.addEventListener('click', onClick);

    return node;
}

/** Убирает всё содержимое узла: панели перерисовываются целиком. */
export function clear(node: HTMLElement): void {
    node.replaceChildren();
}

const controlClasses =
    'w-full rounded-md border border-slate-600 bg-slate-900 px-2 py-1 text-sm text-slate-100 focus:outline-none focus-visible:ring-2 focus-visible:ring-indigo-400';

/** Поле с подписью: одна форма для всех настроек панелей и инспектора. */
export function field(label: string, control: HTMLElement): HTMLLabelElement {
    const node = element('label', { className: 'mb-2 block last:mb-0' });

    node.append(
        element('span', { className: 'mb-1 block text-xs text-slate-400', text: label }),
        control,
    );

    return node;
}

/** Строка ввода: тип задаёт, что именно вводит пользователь. */
export function input(
    type: 'text' | 'number' | 'color' | 'range',
    value: string,
    onChange: (value: string) => void,
): HTMLInputElement {
    const node = element('input', {
        className: type === 'color' ? 'h-8 w-full rounded-md border border-slate-600 bg-slate-900' : controlClasses,
    });

    node.type = type;
    node.value = value;
    node.addEventListener('change', () => onChange(node.value));

    return node;
}

/** Выбор одного значения из списка. */
export function select(
    options: readonly { readonly value: string; readonly title: string }[],
    value: string,
    onChange: (value: string) => void,
): HTMLSelectElement {
    const node = element('select', { className: controlClasses });

    for (const option of options) {
        const item = element('option', { text: option.title });

        item.value = option.value;
        node.append(item);
    }

    node.value = value;
    node.addEventListener('change', () => onChange(node.value));

    return node;
}

/** Многострочный ввод: им правят текст надписи в инспекторе. */
export function textarea(value: string, onChange: (value: string) => void): HTMLTextAreaElement {
    const node = element('textarea', { className: `${controlClasses} min-h-20` });

    node.value = value;
    node.addEventListener('change', () => onChange(node.value));

    return node;
}
