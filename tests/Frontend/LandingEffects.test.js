import assert from 'node:assert/strict';
import { test } from 'node:test';
import { cardTilt } from '../../resources/js/landing-effects.js';

test('карточка наклоняется к курсору и приподнимается', () => {
    assert.equal(cardTilt(0.5, 0.5), 'perspective(900px) rotateX(0deg) rotateY(0deg) translateY(-6px)');
    assert.equal(cardTilt(1, 0), 'perspective(900px) rotateX(5deg) rotateY(5deg) translateY(-6px)');
    assert.equal(cardTilt(0, 1), 'perspective(900px) rotateX(-5deg) rotateY(-5deg) translateY(-6px)');
});

test('наклон остаётся ограниченным, когда курсор выходит за край', () => {
    assert.equal(cardTilt(2, -1), cardTilt(1, 0));
    assert.equal(cardTilt(-2, 3), cardTilt(0, 1));
});
