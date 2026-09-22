import { expect, test } from 'vitest';
import { crossOriginSource } from '../src/plugins/image/cross-origin';

test('адрес стороннего источника получает метку, своего — нет', () => {
    expect(crossOriginSource('https://storage.test/image.jpg', true)).toBe(
        'https://storage.test/image.jpg?cors=1',
    );
    expect(crossOriginSource('https://storage.test/image.jpg?v=2', true)).toBe(
        'https://storage.test/image.jpg?v=2&cors=1',
    );
    expect(crossOriginSource('data:image/png;base64,AAA', false)).toBe('data:image/png;base64,AAA');
    expect(crossOriginSource('', true)).toBe('');
});
