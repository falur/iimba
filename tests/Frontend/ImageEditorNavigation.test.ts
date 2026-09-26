import { expect, test, vi } from 'vitest';
import { registerEditorNavigation } from '../../resources/js/image-editor/navigation';

test('редактор запускается заново при возвращении и не дублируется на текущей странице', () => {
    document.body.innerHTML = '<div data-image-editor></div>';
    const instances: { destroy: ReturnType<typeof vi.fn> }[] = [];
    const mount = vi.fn((_container: HTMLElement) => {
        const instance = { destroy: vi.fn() };
        instances.push(instance);
        return instance;
    });
    const stop = registerEditorNavigation(document, mount);

    document.dispatchEvent(new Event('livewire:navigated'));
    expect(mount).toHaveBeenCalledTimes(1);

    document.dispatchEvent(new Event('livewire:navigating'));
    expect(instances[0].destroy).toHaveBeenCalledTimes(1);
    document.body.innerHTML = '<main>Изображения</main>';
    document.dispatchEvent(new Event('livewire:navigated'));
    expect(mount).toHaveBeenCalledTimes(1);

    document.dispatchEvent(new Event('livewire:navigating'));
    document.body.innerHTML = '<div data-image-editor data-settings="fresh"></div>';
    document.dispatchEvent(new Event('livewire:navigated'));
    expect(mount).toHaveBeenCalledTimes(2);
    expect(mount.mock.calls[1][0]).toBe(document.querySelector('[data-image-editor]'));

    // Назад/вперёд также могут восстановить контейнер из кэша навигации.
    document.dispatchEvent(new Event('livewire:navigating'));
    document.dispatchEvent(new Event('livewire:navigated'));
    expect(mount).toHaveBeenCalledTimes(3);
    expect(instances[1].destroy).toHaveBeenCalledTimes(1);
    stop();
    document.dispatchEvent(new Event('livewire:navigated'));
    expect(mount).toHaveBeenCalledTimes(3);
    expect(instances[2].destroy).toHaveBeenCalledTimes(1);
});

test('загрузка скрипта до появления контейнера не мешает первому входу', () => {
    document.body.innerHTML = '';
    const mount = vi.fn(() => ({ destroy: vi.fn() }));
    const stop = registerEditorNavigation(document, mount);
    expect(mount).not.toHaveBeenCalled();
    document.body.innerHTML = '<div data-image-editor></div>';
    document.dispatchEvent(new Event('livewire:navigated'));
    expect(mount).toHaveBeenCalledTimes(1);
    stop();
});
