/**
 * Разбор сохранённых значений, общий для штриха и фигуры. Испорченное значение
 * не отбрасывает объект целиком: цвет возвращается к заданному, а число
 * зажимается в свои пределы — иначе черновик терял бы рисунок из-за одного поля.
 */

/** Число в пределах; нечисловое значение заменяется запасным. */
export function boundedNumber(value: unknown, fallback: number, min: number, max: number): number {
    return typeof value === 'number' && Number.isFinite(value)
        ? Math.min(max, Math.max(min, value))
        : fallback;
}

/** Целое число в пределах: число сторон, лучей, строк и столбцов. */
export function boundedInteger(value: unknown, fallback: number, min: number, max: number): number {
    return Math.round(boundedNumber(value, fallback, min, max));
}

/** Цвет в форме `#rrggbb`; иное значение заменяется запасным. */
export function parseColor(value: unknown, fallback: string): string {
    return typeof value === 'string' && /^#[0-9a-f]{6}$/i.test(value) ? value : fallback;
}

/** Зажать значение шкалы в её пределы. */
export function clamp(value: number, min: number, max: number): number {
    return Math.min(max, Math.max(min, value));
}
