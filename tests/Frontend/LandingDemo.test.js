import { expect, onTestFinished, test } from 'vitest';
import landingDemo from '../../resources/js/landing-demo.js';

function setup({ reducedMotion = false, videoPlay, visible = true } = {}) {
    let callback;
    let now = 0;
    let intersection;
    let paused = true;
    const originals = new Map();
    const mockGlobal = (name, value) => {
        originals.set(name, Object.getOwnPropertyDescriptor(globalThis, name));
        Object.defineProperty(globalThis, name, { value, configurable: true, writable: true });
    };
    mockGlobal('window', {
        matchMedia: () => ({
            matches: reducedMotion,
            addEventListener: () => {},
            removeEventListener: () => {},
        }),
    });
    mockGlobal('document', {
        hidden: false,
        addEventListener: () => {},
        removeEventListener: () => {},
    });
    mockGlobal('IntersectionObserver', class {
        constructor(listener) { intersection = listener; }
        observe() { intersection([{ isIntersecting: visible }]); }
        disconnect() {}
    });
    mockGlobal('requestAnimationFrame', (next) => { callback = next; return 1; });
    mockGlobal('cancelAnimationFrame', () => { callback = null; });
    const video = {
        currentTime: 0,
        play: videoPlay ?? (() => { paused = false; return Promise.resolve(); }),
        pause: () => { paused = true; },
    };
    const demo = Object.assign(landingDemo(), {
        $refs: { video },
        $el: {},
        $nextTick: (next) => Promise.resolve().then(next),
    });
    onTestFinished(() => {
        demo.destroy();
        for (const [name, descriptor] of originals) {
            if (descriptor) Object.defineProperty(globalThis, name, descriptor);
            else delete globalThis[name];
        }
    });
    demo.init();
    return {
        demo,
        isVideoPaused: () => paused,
        frame() { const next = callback; callback = null; now += 50; next?.(now); },
        setVisible(isIntersecting) { intersection([{ isIntersecting }]); },
    };
}

const flush = async () => { await Promise.resolve(); await Promise.resolve(); await Promise.resolve(); };

test('демо печатает ответ, останавливается на паузе и продолжает с того же места', async () => {
    const state = setup();
    await flush();
    for (let i = 0; i < 15; i++) state.frame();
    const typed = state.demo.typed;
    expect(typed > 0 && typed < state.demo.answer.length).toBe(true);
    state.demo.pause();
    state.frame();
    expect(state.demo.typed).toBe(typed);
    state.demo.play();
    state.frame();
    state.frame();
    expect(state.demo.typed > typed).toBe(true);
});

test('сценарий последовательно показывает чат, картинку и видео', async () => {
    const state = setup();
    await flush();
    for (let i = 0; i < 131; i++) state.frame();
    expect(state.demo.step).toBe(1);
    for (let i = 0; i < 91; i++) state.frame();
    await flush();
    expect(state.demo.step).toBe(2);
    expect(state.isVideoPaused()).toBe(false);
    state.demo.select(1);
    expect(state.isVideoPaused()).toBe(true);
    expect(state.demo.playing).toBe(false);
});

test('при уменьшении движения демо ждёт пользователя и сразу показывает весь ответ', async () => {
    const { demo, frame } = setup({ reducedMotion: true });
    await flush();
    frame();
    expect(demo.playing).toBe(false);
    expect(demo.step).toBe(0);
    expect(demo.typed).toBe(demo.answer.length);
    demo.select(1);
    expect(demo.playing).toBe(false);
});

test('демо начинает сценарий при появлении на экране и останавливается после прокрутки', async () => {
    const state = setup({ visible: false });
    await flush();
    expect(state.demo.playing).toBe(false);
    state.setVisible(true);
    expect(state.demo.playing).toBe(true);
    state.setVisible(false);
    expect(state.demo.playing).toBe(false);
});

test('выбор видео запускает ролик даже при уменьшении движения и повторный выбор начинает его заново', async () => {
    const state = setup({ reducedMotion: true });
    await flush();
    state.demo.select(2, true);
    await flush();
    expect(state.isVideoPaused()).toBe(false);
    state.demo.$refs.video.currentTime = 5;
    state.demo.select(2, true);
    await flush();
    expect(state.demo.$refs.video.currentTime).toBe(0);
    expect(state.isVideoPaused()).toBe(false);
});

test('отказ браузера от воспроизведения оставляет возможность ручного запуска', async () => {
    const { demo } = setup({ videoPlay: () => Promise.reject(new Error('Autoplay blocked')) });
    await flush();
    demo.select(2, true);
    await flush();
    expect(demo.playing).toBe(false);
    expect(demo.videoFailed).toBe(false);
});

test('переключение шага до запуска видео отменяет его воспроизведение', async () => {
    const state = setup();
    await flush();
    state.demo.select(2, true);
    state.demo.select(0);
    await flush();
    expect(state.isVideoPaused()).toBe(true);
    expect(state.demo.step).toBe(0);
});

test('ошибка загрузки видео останавливает демо и сохраняет исходную картинку', async () => {
    const { demo } = setup();
    await flush();
    demo.select(2, true);
    demo.failVideo();
    await flush();
    expect(demo.videoFailed).toBe(true);
    expect(demo.playing).toBe(false);
    expect(demo.step).toBe(2);
});
