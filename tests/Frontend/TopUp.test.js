import { expect, test, vi } from 'vitest';
import topUp from '../../resources/js/top-up.js';

test('открытие синхронно показывает форму и возвращает сумму по умолчанию', () => {
    const wire = { amount: '2500', showTopUp: false, $errors: { clear: vi.fn() } };
    const modal = topUp(wire);

    modal.openTopUp();
    expect(wire.showTopUp).toBe(true);
    expect(wire.amount).toBe('1000');
    expect(wire.$errors.clear).toHaveBeenCalledWith();

    modal.closeTopUp();
    expect(wire.showTopUp).toBe(false);
    wire.amount = '5000';
    modal.openTopUp();
    expect(wire.amount).toBe('1000');
    expect(wire.showTopUp).toBe(true);
});

test('готовая сумма меняет поле сразу и очищает ошибку суммы', () => {
    const wire = { amount: '99', showTopUp: true, $errors: { clear: vi.fn() } };

    topUp(wire).useQuickAmount('500');

    expect(wire.amount).toBe('500');
    expect(wire.showTopUp).toBe(true);
    expect(wire.$errors.clear).toHaveBeenCalledWith('amount');
});
