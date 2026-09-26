/**
 * Установка приложения на устройство: регистрация service worker и кнопка
 * установки в шапке кабинета. Без worker браузер не предлагает установку
 * и не показывает экран «Нет соединения».
 */

/**
 * Отложенное приглашение браузера живёт в модуле, а не в компоненте разметки:
 * событие `beforeinstallprompt` приходит один раз на загрузку документа,
 * а переход `wire:navigate` документ не перезагружает и собирает компонент
 * заново. Хранись оно в компоненте — кнопка исчезала бы на первом же переходе.
 */
const installPrompt = {
    deferred: null,
    installed: false,
};

/**
 * Страница открыта в автономном окне — приложение уже установлено, и место
 * кнопки занимает само окно.
 */
function inStandaloneWindow() {
    return window.matchMedia('(display-mode: standalone)').matches;
}

window.addEventListener('beforeinstallprompt', (event) => {
    // Собственный баннер браузера отменяется: приглашение показывает кнопка
    // приложения, и показывает его тогда, когда человек сам её нажал.
    // Отменяется он и тогда, когда кнопка выключена настройкой: иначе место
    // убранной кнопки занял бы баннер, показом которого приложение не управляет,
    // а установка осталась бы в меню браузера — там, где её и ищут.
    event.preventDefault();

    if (installPrompt.installed || inStandaloneWindow()) {
        return;
    }

    installPrompt.deferred = event;
});

window.addEventListener('appinstalled', () => {
    installPrompt.deferred = null;
    installPrompt.installed = true;
});

/**
 * Адрес регистрации worker с отпечатком сборки фронтенда из мета-тега разметки.
 *
 * Сам файл `sw.js` от выката к выкату не меняется, а браузер перечитывает worker
 * только при смене его адреса или содержимого. Без отпечатка закэшированный
 * офлайн-экран оставался бы навсегда со ссылками на файлы прошлой сборки —
 * и однажды открылся бы без стилей и шрифтов. Отпечаток меняет адрес на каждой
 * сборке: браузер ставит worker заново, и тот заново кладёт экран в кэш.
 *
 * Отпечатка нет только в режиме разработки, когда сборки ещё нет: тогда адрес
 * остаётся прежним, а свежесть страниц обеспечивает сам сервер разработки.
 */
function serviceWorkerUrl() {
    const version = document.querySelector('meta[name="build-version"]')?.content ?? '';

    return version === '' ? '/sw.js' : `/sw.js?v=${encodeURIComponent(version)}`;
}

/**
 * Регистрация ждёт загрузки страницы: worker нужен со следующего перехода,
 * а не на первой отрисовке, и его скачивание не должно соперничать
 * со стилями и скриптами самой страницы.
 */
export default function registerServiceWorker() {
    if (! ('serviceWorker' in navigator)) {
        return;
    }

    window.addEventListener('load', () => {
        navigator.serviceWorker.register(serviceWorkerUrl(), { scope: '/' }).catch(() => {
            // Установка и офлайн-экран не состоятся — на работе страниц это
            // не сказывается, и сообщать человеку не о чем.
        });
    });
}

export function installButton() {
    return {
        available: false,
        onAvailable: null,
        onInstalled: null,

        init() {
            this.available = installPrompt.deferred !== null;

            // Слушатели модуля добавлены раньше, поэтому к этому моменту
            // отложенное приглашение уже сохранено.
            this.onAvailable = () => {
                this.available = installPrompt.deferred !== null;
            };
            this.onInstalled = () => {
                this.available = false;
            };

            window.addEventListener('beforeinstallprompt', this.onAvailable);
            window.addEventListener('appinstalled', this.onInstalled);
        },

        destroy() {
            window.removeEventListener('beforeinstallprompt', this.onAvailable);
            window.removeEventListener('appinstalled', this.onInstalled);
        },

        async install() {
            const prompt = installPrompt.deferred;

            if (prompt === null) {
                return;
            }

            // Событие расходуется по любому исходу — и на согласии, и на отказе,
            // — поэтому кнопка прячется до самого показа приглашения.
            installPrompt.deferred = null;
            this.available = false;

            await prompt.prompt();
            await prompt.userChoice;
        },
    };
}
