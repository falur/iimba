import { expect, test } from 'vitest';
import landingBackground from '../../resources/js/landing-background.js';

for (const reducedMotion of [false, true]) {
    test(`инициализирует фон без хранилища при reduced motion = ${reducedMotion}`, () => {
        const previous = Object.getOwnPropertyDescriptor(globalThis, 'window');
        Object.defineProperty(globalThis, 'window', { configurable: true, value: {
            get localStorage() { throw new Error('Storage blocked'); },
            matchMedia: () => ({ matches: reducedMotion }),
        } });
        try {
            const background = landingBackground();
            background.$nextTick = (callback) => callback();
            background.$refs = { canvas: { getContext: () => null } };
            background.init();
            expect(background.playing).toBe(!reducedMotion);
        } finally {
            if (previous) Object.defineProperty(globalThis, 'window', previous);
            else delete globalThis.window;
        }
    });
}
