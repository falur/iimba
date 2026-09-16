import tailwindcss from '@tailwindcss/vite';
import { defineConfig } from 'vite';

// Пакет собирается библиотекой: приложение подключает `dist`, а не исходники.
// Песочница `index.html` живёт рядом и нужна только dev-серверу — сборка её не трогает.
export default defineConfig({
    plugins: [tailwindcss()],
    build: {
        lib: {
            entry: 'src/index.ts',
            formats: ['es'],
            fileName: 'editor',
            cssFileName: 'editor',
        },
        sourcemap: true,
        emptyOutDir: true,
    },
    server: {
        // Песочница открывается в браузере снаружи контейнера Node,
        // поэтому слушаем все интерфейсы на том же порту, что и dev-сервер приложения.
        host: '0.0.0.0',
        port: 5173,
        strictPort: true,
    },
});
