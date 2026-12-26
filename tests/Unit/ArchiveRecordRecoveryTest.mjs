import assert from 'node:assert/strict';
import test from 'node:test';
import { archiveRoutes } from './support/archiveForm.mjs';
import { loadVueModule } from './support/mountVue.mjs';

const { buildRecoveryLinks } = loadVueModule(
    'resources/js/composables/useArchiveRecordSave.ts',
    { ...archiveRoutes, '@inertiajs/vue3': {} },
);

test('record recovery links are empty before a submission', () => {
    assert.equal(buildRecoveryLinks(null).length, 0);
});

test('record recovery points to the submitted source for a new record', () => {
    const links = buildRecoveryLinks({
        source: 'revision',
        originalParentId: 1,
        targetParentId: 2,
        recordId: null,
    });
    assert.deepEqual(
        Array.from(links, ({ url }) => url),
        ['/archive/materials/2'],
    );
});

test('record recovery shows a single link when the source did not change', () => {
    const links = buildRecoveryLinks({
        source: 'metric',
        originalParentId: 2,
        targetParentId: 2,
        recordId: 4,
    });
    assert.deepEqual(
        Array.from(links, ({ url }) => url),
        ['/archive/books/2/records/4'],
    );
});
