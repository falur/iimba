import { expect, test } from 'vitest';
import { cardTilt } from '../../resources/js/landing-effects.js';

test('карточка наклоняется к курсору и приподнимается', () => {
    expect(cardTilt(0.5, 0.5)).toBe('perspective(900px) rotateX(0deg) rotateY(0deg) translateY(-6px)');
    expect(cardTilt(1, 0)).toBe('perspective(900px) rotateX(5deg) rotateY(5deg) translateY(-6px)');
    expect(cardTilt(0, 1)).toBe('perspective(900px) rotateX(-5deg) rotateY(-5deg) translateY(-6px)');
});

test('наклон остаётся ограниченным, когда курсор выходит за край', () => {
    expect(cardTilt(2, -1)).toBe(cardTilt(1, 0));
    expect(cardTilt(-2, 3)).toBe(cardTilt(0, 1));
});
