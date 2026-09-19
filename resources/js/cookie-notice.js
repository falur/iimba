const STORAGE_KEY = 'iimba-cookie-notice';

/**
 * Приватное окно и запрет хранилища на обращение к localStorage отвечают
 * исключением. Отказ хранилища не повод прятать уведомление: тогда плашка
 * показывается снова, а нажатие просто ничего не запоминает.
 */
function readAccepted() {
    try {
        return localStorage.getItem(STORAGE_KEY) === 'accepted';
    } catch {
        return false;
    }
}

function rememberAccepted() {
    try {
        localStorage.setItem(STORAGE_KEY, 'accepted');
    } catch {
        // Запоминать негде — плашка придёт при следующем посещении.
    }
}

export default function cookieNotice() {
    return {
        accepted: true,

        init() {
            this.accepted = readAccepted();
        },

        accept() {
            this.accepted = true;
            rememberAccepted();
        },
    };
}
