<div class="shrink-0" x-data x-init="$el.querySelectorAll('button').forEach((button, index) => { const labels = ['Тёмная тема', 'Системная тема', 'Светлая тема']; button.setAttribute('aria-label', labels[index]); button.setAttribute('title', labels[index]); })" role="group" aria-label="Цветовая тема">
    <x-theme-switch sm />
</div>
