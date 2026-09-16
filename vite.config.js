import tailwindcss from '@tailwindcss/vite';
import laravel from 'laravel-vite-plugin';
import { bunny } from 'laravel-vite-plugin/fonts';
import { defineConfig, lazyPlugins } from 'vite-plus';

// Внутри контейнера dev-сервер всегда слушает 5173, наружу его публикует
// Docker на VITE_PORT — именно этот порт должен попасть в hot-файл и в HMR.
const hostPort = Number(process.env.VITE_PORT ?? 5173);

export default defineConfig({
    plugins: lazyPlugins(() => [
        laravel({
            input: ['resources/css/app.css', 'resources/js/app.js', 'resources/js/editor.js'],
            refresh: true,
            fonts: [
                bunny('Instrument Sans', {
                    weights: [400, 500, 600],
                }),
            ],
        }),
        tailwindcss(),
    ]),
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
