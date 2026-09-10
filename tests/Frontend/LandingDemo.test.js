import assert from 'node:assert/strict';
import { test } from 'node:test';
import landingDemo from '../../resources/js/landing-demo.js';

function setup(t, { reducedMotion = false, videoPlay, visible = true } = {}) {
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
    t.after(() => {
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

test('демо печатает ответ, останавливается на паузе и продолжает с того же места', async (t) => {
    const state = setup(t);
    await flush();
    for (let i = 0; i < 15; i++) state.frame();
    const typed = state.demo.typed;
    assert.ok(typed > 0 && typed < state.demo.answer.length);
    state.demo.pause();
    state.frame();
    assert.equal(state.demo.typed, typed);
    state.demo.play();
    state.frame();
    state.frame();
    assert.ok(state.demo.typed > typed);
});

test('сценарий последовательно показывает чат, картинку и видео', async (t) => {
    const state = setup(t);
    await flush();
    for (let i = 0; i < 131; i++) state.frame();
    assert.equal(state.demo.step, 1);
    for (let i = 0; i < 91; i++) state.frame();
    await flush();
    assert.equal(state.demo.step, 2);
    assert.equal(state.isVideoPaused(), false);
    state.demo.select(1);
    assert.equal(state.isVideoPaused(), true);
    assert.equal(state.demo.playing, false);
});

test('при уменьшении движения демо ждёт пользователя и сразу показывает весь ответ', async (t) => {
    const { demo, frame } = setup(t, { reducedMotion: true });
    await flush();
    frame();
    assert.equal(demo.playing, false);
    assert.equal(demo.step, 0);
    assert.equal(demo.typed, demo.answer.length);
    demo.select(1);
    assert.equal(demo.playing, false);
});

test('демо начинает сценарий при появлении на экране и останавливается после прокрутки', async (t) => {
    const state = setup(t, { visible: false });
    await flush();
    assert.equal(state.demo.playing, false);
    state.setVisible(true);
    assert.equal(state.demo.playing, true);
    state.setVisible(false);
    assert.equal(state.demo.playing, false);
});

test('выбор видео запускает ролик даже при уменьшении движения и повторный выбор начинает его заново', async (t) => {
    const state = setup(t, { reducedMotion: true });
    await flush();
    state.demo.select(2, true);
    await flush();
    assert.equal(state.isVideoPaused(), false);
    state.demo.$refs.video.currentTime = 5;
    state.demo.select(2, true);
    await flush();
    assert.equal(state.demo.$refs.video.currentTime, 0);
    assert.equal(state.isVideoPaused(), false);
});

test('отказ браузера от воспроизведения оставляет возможность ручного запуска', async (t) => {
    const { demo } = setup(t, { videoPlay: () => Promise.reject(new Error('Autoplay blocked')) });
    await flush();
    demo.select(2, true);
    await flush();
    assert.equal(demo.playing, false);
    assert.equal(demo.videoFailed, false);
});

test('переключение шага до запуска видео отменяет его воспроизведение', async (t) => {
    const state = setup(t);
    await flush();
    state.demo.select(2, true);
    state.demo.select(0);
    await flush();
    assert.equal(state.isVideoPaused(), true);
    assert.equal(state.demo.step, 0);
});

test('ошибка загрузки видео останавливает демо и сохраняет исходную картинку', async (t) => {
    const { demo } = setup(t);
    await flush();
    demo.select(2, true);
    demo.failVideo();
    await flush();
    assert.equal(demo.videoFailed, true);
    assert.equal(demo.playing, false);
    assert.equal(demo.step, 2);
});
