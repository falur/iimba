import tailwindcss from '@tailwindcss/vite';
import vue from '@vitejs/plugin-vue';
import { fileURLToPath } from 'node:url';
import { defineConfig } from 'vite-plus';

// Собственный тулчейн пакета: конфиги приложения сюда не достают, а всё, что
// нужно самому пакету, объявлено здесь и в его манифесте. Один файл обслуживает
// обе задачи: `vp dev` поднимает песочницу из `index.html`, `vp build` собирает
// библиотеку из `src/index.ts`.
export default defineConfig({
    base: './',
    plugins: [vue(), tailwindcss()],

    resolve: {
        alias: {
            '@': fileURLToPath(new URL('./src', import.meta.url)),
        },
    },

    // Библиотека собирается самодостаточной, вместе с Vue: приложение подключает
    // один собранный вход и своей копии Vue не держит.
    build: {
        assetsDir: '',
        lib: {
            entry: fileURLToPath(new URL('./src/index.ts', import.meta.url)),
            name: 'IimbaImageEditor',
            formats: ['es'],
            fileName: () => 'image-editor.js',
            cssFileName: 'image-editor',
        },
        emptyOutDir: true,
        sourcemap: true,
    },

    fmt: {
        ignorePatterns: ['dist/**', 'node_modules/**'],
        singleQuote: true,
        semi: true,
        sortPackageJson: true,
    },

    lint: {
        ignorePatterns: ['dist/**', 'node_modules/**'],
        plugins: ['typescript', 'vue'],
        // Типы проверяет `npm run typecheck`: однофайловые компоненты понимает
        // только `vue-tsc`, а разбор `.vue` из линтера потребовал бы заглушки
        // модуля, которая обесценила бы типы самих компонентов.
        options: {
            typeAware: false,
            typeCheck: false,
        },
        rules: {
            // В рабочей сборке пакета вывода в консоль браузера нет: ошибка
            // показывается пользователю текстом в интерфейсе редактора.
            'no-console': 'error',
        },
    },

    test: {
        include: ['tests/**/*.test.ts'],
    },
});
