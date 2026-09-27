import { expect, test } from 'vitest';
import generationSubmit from '../../resources/js/generation-submit.js';

function button(wire, config = {}) {
    const root = document.createElement('div');
    root.setAttribute('wire:id', 'studio');
    const element = document.createElement('div');
    root.append(element);
    element.dataset.config = JSON.stringify({ label: 'Создать', required: {}, errors: {}, ...config });
    const state = generationSubmit(wire);
    state.$el = element;
    state.readConfig();
    return state;
}

test('пустое поле и пробелы сразу объясняют блокировку, ввод снимает её без запроса', () => {
    const wire = { prompt: '' };
    const state = button(wire, { required: { prompt: 'Введите промпт' } });
    expect(state.label).toBe('Введите промпт');
    wire.prompt = '   ';
    expect(state.missing).toBe('Введите промпт');
    wire.prompt = 'Горы';
    expect(state.label).toBe('Создать');
    expect(state.missing).toBe('');
});

test('режим с файлом принимает как загрузку, так и генерацию из истории', () => {
    const wire = { sourceFile: null, sourceGenerationId: null };
    const state = button(wire, { sourceRequired: true });
    expect(state.missing).toBe('Загрузите или выберите исходный файл');
    wire.sourceGenerationId = 42;
    expect(state.missing).toBe('');
    wire.sourceGenerationId = null;
    wire.sourceFile = 'temporary-upload';
    expect(state.missing).toBe('');
});

test('необязательный промпт не блокирует расшифровку, нулевое начало диапазона заполнено', () => {
    const state = button({ prompt: '', sourceFile: 'file', rangeStartSeconds: 0 }, {
        sourceRequired: true,
        required: { rangeStartSeconds: 'Укажите начало' },
    });
    expect(state.missing).toBe('');
});

test('ошибка баланса показывается дословно и не запрещает повтор после пополнения', () => {
    const wire = { prompt: 'Горы' };
    const state = button(wire, { errors: { prompt: ['Недостаточно средств.'] } });
    expect(state.label).toBe('Недостаточно средств.');
    expect(state.missing).toBe('');
    wire.prompt = 'Море';
    expect(state.label).toBe('Создать');
});

test('загрузка приоритетнее пустых полей, завершение и отмена убирают индикатор', () => {
    const state = button({ prompt: '' }, { required: { prompt: 'Введите промпт' } });
    const event = { target: state.$el, detail: { property: 'sourceFile' } };
    state.upload(event, 'start');
    expect(state.uploading).toBe(true);
    expect(state.label).toBe('Загрузка файла…');
    state.upload(event, 'finish');
    expect(state.uploading).toBe(false);
    state.upload(event, 'start');
    state.upload(event, 'cancel');
    expect(state.label).toBe('Введите промпт');
});

test('ошибка загрузки заметна и очищается при повторной загрузке', () => {
    const state = button({});
    const event = { target: state.$el, detail: { property: 'sourceFile' } };
    state.upload(event, 'error');
    expect(state.label).toBe('Не удалось загрузить файл. Попробуйте ещё раз.');
    expect(state.blocked).toBe(true);
    state.upload(event, 'start');
    expect(state.label).toBe('Загрузка файла…');
});

test('загрузка другого компонента не влияет на кнопку', () => {
    const state = button({});
    const other = button({});
    state.upload({ target: other.$el }, 'start');
    expect(state.uploading).toBe(false);
});

test('выбор исходника из истории снимает ошибку неудачной загрузки', () => {
    const wire = { sourceGenerationId: null, sourceFile: null };
    const state = button(wire, { sourceRequired: true });
    state.sourceChanged();
    state.upload({ target: state.$el }, 'error');
    wire.sourceGenerationId = 12;
    state.sourceChanged();
    expect(state.blocked).toBe(false);
    expect(state.label).toBe('Создать');
});

test('смена модели обновляет обязательные поля и учитывает вложенные параметры', () => {
    const state = button({ prompt: '', parameterValues: { size: '' } });
    state.$el.dataset.config = JSON.stringify({ label: 'Создать', required: { 'parameterValues.size': 'Выберите размер' }, errors: {} });
    state.readConfig();
    expect(state.label).toBe('Выберите размер');
});
