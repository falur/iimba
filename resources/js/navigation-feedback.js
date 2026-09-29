export default function navigationFeedback(page = document, visit = href => page.defaultView?.location.assign(href)) {
    let revision = 0;
    let recoveryTimeout;
    let fallbackTimeout;

    const reset = () => {
        revision++;
        clearTimeout(recoveryTimeout);
        clearTimeout(fallbackTimeout);
        const content = page.querySelector('[data-navigation-content]');
        const loader = page.querySelector('[data-navigation-loader]');
        if (content) content.hidden = false;
        if (loader) loader.hidden = true;
        page.querySelector('main')?.removeAttribute('aria-busy');
        page.querySelectorAll('[data-navigation-pending]').forEach(link => link.removeAttribute('data-navigation-pending'));
    };

    const start = event => {
        reset();
        const currentRevision = revision;
        // Другие обработчики могут отменить переход в том же событии.
        queueMicrotask(() => {
            if (event.defaultPrevented || currentRevision !== revision || event.detail.cached) return;
            const destination = event.detail.url;
            const link = [...page.querySelectorAll('[data-navigation-section]')].find(link => link.href === destination.href);
            const loader = page.querySelector('[data-navigation-loader]');
            const content = page.querySelector('[data-navigation-content]');
            if (!link || !loader || !content) return;

            loader.querySelector('[data-navigation-title]').textContent = link.textContent.trim();
            const recovery = loader.querySelector('[data-navigation-recovery]');
            recovery.hidden = true;
            recovery.querySelector('a').href = destination.href;
            content.hidden = true;
            loader.hidden = false;
            page.querySelector('main').setAttribute('aria-busy', 'true');
            link.setAttribute('data-navigation-pending', '');
            page.defaultView?.scrollTo({ top: 0, behavior: 'instant' });
            recoveryTimeout = setTimeout(() => { recovery.hidden = false; }, 2500);
            // Livewire не открывает страницу обычным переходом при сетевой ошибке,
            // если браузер по-прежнему считает себя онлайн.
            fallbackTimeout = setTimeout(() => { visit(destination.href); }, 5000);
        });
    };

    page.addEventListener('livewire:navigate', start);
    page.addEventListener('livewire:navigating', reset);
    page.addEventListener('livewire:navigated', reset);

    return () => {
        reset();
        page.removeEventListener('livewire:navigate', start);
        page.removeEventListener('livewire:navigating', reset);
        page.removeEventListener('livewire:navigated', reset);
    };
}
