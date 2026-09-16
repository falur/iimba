import assert from 'node:assert/strict';
import { test } from 'node:test';

import {
    clampExportScale,
    defaultMaxExportScale,
    exportFileName,
    normalizeExportSettings,
} from './export-file.ts';

test('имя файла называет основу, дату до минуты и формат', () => {
    const moment = new Date(2026, 8, 16, 9, 5);

    assert.equal(exportFileName('png', moment), 'редактор-2026-09-16-0905.png');
    assert.equal(exportFileName('jpeg', moment), 'редактор-2026-09-16-0905.jpg');
    assert.equal(
        exportFileName('png', moment, { baseName: 'обложка' }),
        'обложка-2026-09-16-0905.png',
    );
});

test('масштаб снимка прижимается к пределу плагина', () => {
    assert.equal(clampExportScale(2), 2);
    assert.equal(clampExportScale(99), defaultMaxExportScale);
    assert.equal(clampExportScale(99, { maxScale: 8 }), 8);
    assert.equal(clampExportScale(0), 1);
    assert.equal(clampExportScale(Number.NaN), 1);
    assert.equal(clampExportScale(0.01), 0.1);
});

test('незнакомый формат заменяется первым разрешённым', () => {
    assert.equal(normalizeExportSettings({ format: 'jpeg' }).format, 'jpeg');
    assert.equal(normalizeExportSettings({ format: 'jpeg' }, { formats: ['png'] }).format, 'png');
    assert.equal(normalizeExportSettings({}).format, 'png');
});

test('качество применяется к JPEG и прижимается к диапазону', () => {
    assert.equal(normalizeExportSettings({ format: 'jpeg', quality: 0.5 }).quality, 0.5);
    assert.equal(normalizeExportSettings({ format: 'jpeg', quality: 5 }).quality, 1);
    assert.equal(normalizeExportSettings({ format: 'jpeg', quality: 0 }).quality, 0.1);
});

test('у PNG качество не применяется', () => {
    assert.equal(normalizeExportSettings({ format: 'png', quality: 0.3 }).quality, 1);
});

test('настройки целиком приводятся к допустимым одним вызовом', () => {
    assert.deepEqual(
        normalizeExportSettings({ format: 'jpeg', scale: 12, quality: 0.8 }, { maxScale: 3 }),
        { format: 'jpeg', scale: 3, quality: 0.8 },
    );
});
