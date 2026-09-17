import { readFileSync } from 'node:fs';
import { resolve } from 'node:path';
import tailwindcss from '@tailwindcss/vite';
import laravel from 'laravel-vite-plugin';
import { bunny } from 'laravel-vite-plugin/fonts';
import { defineConfig, lazyPlugins } from 'vite-plus';

// Внутри контейнера dev-сервер всегда слушает 5173, наружу его публикует
// Docker на VITE_PORT — именно этот порт должен попасть в hot-файл и в HMR.
const hostPort = Number(process.env.VITE_PORT ?? 5173);

// Скрипты TallStackUI собираются в бандл приложения, а не запрашиваются
// маршрутом пакета: иначе каждый из них занимал бы обработчик PHP на первой
// загрузке страницы. Имена файлов в поставке несут отпечаток содержимого
// и меняются с каждым выпуском, поэтому пути берутся из её же перечня сборки:
// в `app.js` остаются постоянные имена, а подстановка обновляется сама.
const tallStackUiDistribution = 'vendor/tallstackui/tallstackui/dist';

const tallStackUiModules = Object.fromEntries(
    Object.entries(
        JSON.parse(readFileSync(`${tallStackUiDistribution}/.vite/manifest.json`, 'utf8')),
    )
        .filter(([, entry]) => entry.isEntry)
        .map(([name, entry]) => [
            name.replace(/^js\//, '').replace(/\.js$/, ''),
            resolve(tallStackUiDistribution, entry.file),
        ]),
);

export default defineConfig({
    plugins: lazyPlugins(() => [
        laravel({
            input: ['resources/css/app.css', 'resources/js/app.js'],
            refresh: true,
            fonts: [
                bunny('Instrument Sans', {
                    weights: [400, 500, 600],
                }),
            ],
        }),
        tailwindcss(),
    ]),
    resolve: {
        alias: tallStackUiModules,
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
