---
date: 2026-09-19 20:17
source: text
status: done
---

# Удаление кнопки «К файлам»

По комментарию пользователя удалена кнопка «К файлам» из заголовка `packages/image-editor/src/plugins/image/ImageEffectsPanel.vue`.

Проверки: `make npm ARGS="run check --workspace @iimba/image-editor"`, `make npm ARGS="run build"`, `git diff --check`. Проверено отсутствие текста кнопки в шаблоне. Новые тесты не нужны для удаления элемента интерфейса; по правилам пакета Vue-компоненты не покрываются unit-тестами.

Изменения не закоммичены.
