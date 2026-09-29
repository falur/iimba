import { afterEach, beforeEach, expect, test, vi } from 'vitest';
import navigationFeedback from '../../resources/js/navigation-feedback.js';

let dispose;
let visit;
const navigate = (path, options = {}) => {
    const event = new CustomEvent('livewire:navigate', {
        cancelable: true,
        detail: { url: new URL(path, 'https://example.test'), ...options },
    });
    document.dispatchEvent(event);
    return event;
};

beforeEach(() => {
    document.body.innerHTML = `
        <nav><a data-navigation-section href="https://example.test/video">Видео</a>
        <a data-navigation-section href="https://example.test/audio">Аудио</a></nav>
        <main><section data-navigation-loader hidden>
            <h1 data-navigation-title></h1>
            <p data-navigation-recovery hidden><a>Открыть страницу заново</a></p>
        </section><div data-navigation-content>Текущая форма</div></main>`;
    visit = vi.fn();
    dispose = navigationFeedback(document, visit);
});

afterEach(() => { dispose(); vi.useRealTimers(); });

test('нажатие показывает выбранный раздел до ответа сервера, перед заменой DOM состояние очищается', async () => {
    navigate('/video');
    await Promise.resolve();
    expect(document.querySelector('[data-navigation-loader]').hidden).toBe(false);
    expect(document.querySelector('[data-navigation-title]').textContent).toBe('Видео');
    expect(document.querySelector('[data-navigation-content]').hidden).toBe(true);
    expect(document.querySelector('main').getAttribute('aria-busy')).toBe('true');

    document.dispatchEvent(new Event('livewire:navigating'));
    expect(document.querySelector('[data-navigation-content]').hidden).toBe(false);
    expect(document.querySelector('[data-navigation-loader]').hidden).toBe(true);
    expect(document.querySelector('[data-navigation-pending]')).toBeNull();
});

test('отменённый, кэшированный и посторонний переход не скрывают форму', async () => {
    navigate('/video').preventDefault();
    await Promise.resolve();
    expect(document.querySelector('[data-navigation-content]').hidden).toBe(false);
    navigate('/audio', { cached: true });
    await Promise.resolve();
    expect(document.querySelector('[data-navigation-content]').hidden).toBe(false);
    navigate('/account/profile');
    await Promise.resolve();
    expect(document.querySelector('[data-navigation-content]').hidden).toBe(false);
});

test('быстрое переключение оставляет последний раздел, завершение не воскрешает лоудер', async () => {
    navigate('/video');
    navigate('/audio');
    await Promise.resolve();
    expect(document.querySelector('[data-navigation-title]').textContent).toBe('Аудио');
    navigate('/video');
    document.dispatchEvent(new Event('livewire:navigated'));
    await Promise.resolve();
    expect(document.querySelector('[data-navigation-loader]').hidden).toBe(true);
});

test('при зависшем запросе доступен обычный переход для повторной загрузки', async () => {
    vi.useFakeTimers({ toFake: ['setTimeout', 'clearTimeout'] });
    navigate('/audio');
    await Promise.resolve();
    const recovery = document.querySelector('[data-navigation-recovery]');
    expect(recovery.hidden).toBe(true);
    vi.advanceTimersByTime(2500);
    expect(recovery.hidden).toBe(false);
    expect(recovery.querySelector('a').href).toBe('https://example.test/audio');
    expect(visit).not.toHaveBeenCalled();
    vi.advanceTimersByTime(2500);
    expect(visit).toHaveBeenCalledExactlyOnceWith('https://example.test/audio');
});

test('завершённый переход не запускает запасной переход браузера', async () => {
    vi.useFakeTimers({ toFake: ['setTimeout', 'clearTimeout'] });
    navigate('/video');
    await Promise.resolve();
    document.dispatchEvent(new Event('livewire:navigating'));
    vi.advanceTimersByTime(5000);
    expect(visit).not.toHaveBeenCalled();
});

test('новый переход заменяет запасной адрес и отменённый переход очищает ожидание', async () => {
    vi.useFakeTimers({ toFake: ['setTimeout', 'clearTimeout'] });
    navigate('/video');
    await Promise.resolve();
    navigate('/audio');
    await Promise.resolve();
    vi.advanceTimersByTime(5000);
    expect(visit).toHaveBeenCalledExactlyOnceWith('https://example.test/audio');

    navigate('/video').preventDefault();
    await Promise.resolve();
    vi.advanceTimersByTime(5000);
    expect(visit).toHaveBeenCalledTimes(1);
});
