// Service worker приложения. Он существует ради двух вещей: экрана «Нет
// соединения» вместо ошибки браузера и самой возможности установки — своё
// приглашение браузер предлагает только сайту с обработчиком `fetch`.
//
// В кэше worker лежит ровно одна страница — офлайн-экран. Собранная статика
// сюда не кладётся: она отдаётся с `immutable` на год и без сети доступна
// из HTTP-кэша браузера, а копия в кэше worker росла бы с каждой сборкой.
//
// Экран в кэше обновляется сам: адрес регистрации worker несёт отпечаток сборки
// (`resources/js/pwa.js`), поэтому каждая сборка ставит worker заново, а его
// установка перекладывает в кэш свежую страницу — со ссылками на файлы этой
// сборки. Имя кэша меняется только вместе с самой схемой хранения; кэши
// с прежними именами удаляются при активации.
const CACHE_NAME = 'iimba-offline-v1';
const OFFLINE_URL = '/offline';

self.addEventListener('install', (event) => {
    event.waitUntil(
        caches
            .open(CACHE_NAME)
            // `cache: 'reload'` берёт страницу у сервера, а не из HTTP-кэша
            // браузера: в кэш worker обязана попасть свежая версия экрана.
            .then((cache) => cache.add(new Request(OFFLINE_URL, { cache: 'reload' })))
            .then(() => self.skipWaiting()),
    );
});

self.addEventListener('activate', (event) => {
    event.waitUntil(
        caches
            .keys()
            .then((names) => Promise.all(
                names.filter((name) => name !== CACHE_NAME).map((name) => caches.delete(name)),
            ))
            .then(() => self.clients.claim()),
    );
});

// Worker вмешивается в один вид запросов — навигационный, то есть открытие
// страницы целиком: запуск с иконки, ввод адреса, обновление страницы. Всё
// прочее — стили, скрипты, картинки, запросы Livewire, загрузка и отдача
// файлов — уходит в сеть так, будто worker не установлен.
self.addEventListener('fetch', (event) => {
    if (event.request.mode !== 'navigate') {
        return;
    }

    event.respondWith(
        fetch(event.request).catch(() => caches.open(CACHE_NAME).then((cache) => cache.match(OFFLINE_URL))),
    );
});
