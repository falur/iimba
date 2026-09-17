import tailwindcss from '@tailwindcss/vite';
import laravel from 'laravel-vite-plugin';
import { bunny } from 'laravel-vite-plugin/fonts';
import { defineConfig, lazyPlugins } from 'vite-plus';

// Внутри контейнера dev-сервер всегда слушает 5173, наружу его публикует
// Docker на VITE_PORT — именно этот порт должен попасть в hot-файл и в HMR.
const hostPort = Number(process.env.VITE_PORT ?? 5173);

// Конфиг приложения. Пакет `packages/image-editor` проверяется своими командами
// из своего каталога, поэтому корневые проверки его файлы не трогают: тесты
// приложения ограничены `tests/Frontend`, а формат и линт корень не задаёт —
// Vite+ подмешивает корневой блок в запуск внутри рабочего пространства,
// и запрет `packages/**` здесь отключил бы собственные проверки пакета.
export default defineConfig({
    // Корень рабочего пространства — сам сайт: без этой строки `vp build`
    // и `vp dev` требуют явно назвать пакет, потому что рядом лежит ещё один.
    defaultPackage: '.',

    plugins: lazyPlugins(() => [
        laravel({
            input: ['resources/css/app.css', 'resources/js/app.js', 'resources/js/image-editor.ts'],
            refresh: true,
            fonts: [
                bunny('Instrument Sans', {
                    weights: [400, 500, 600],
                }),
            ],
        }),
        tailwindcss(),
    ]),
    // Тесты приложения — чистая логика его скриптов: лендинга и адаптера
    // данных редактора.
    test: {
        include: ['tests/Frontend/**/*.test.{js,ts}'],
    },

    server: {
        cors: true,
        // Dev-сервер живёт в контейнере, а браузер обращается к нему снаружи:
        // слушаем все интерфейсы, но в hot-файл и HMR отдаём адрес хоста.
        host: '0.0.0.0',
        port: 5173,
        strictPort: true,
        hmr: {
            host: 'localhost',
            clientPort: hostPort,
        },
        watch: {
            // Bind-mount не отдаёт inotify-события контейнеру, поэтому опрос обязателен.
            usePolling: true,
            ignored: [
                '**/.agents/**',
                '**/.claude/**',
                '**/.cursor/**',
                '**/.junie/**',
                '**/storage/framework/views/**',
                '**/vendor/**',
            ],
        },
    },
});
