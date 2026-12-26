import assert from 'node:assert/strict';
import { File } from 'node:buffer';
import test from 'node:test';
import { mountArchiveForm } from './support/archiveForm.mjs';
import { click, input } from './support/mountVue.mjs';

const records = [
    {
        type: 'death',
        transcription: 'Арыгінал',
        translation: 'Пераклад',
        dates: [],
        source: 'Архіў',
    },
];

const previewUrl = '/archive/books/7/import/preview';
const importUrl = '/archive/books/7/import';
const previewLabel = 'Папярэдні прагляд';
const importLabel = 'Дадаць усе запісы (1)';

function mountForm(t) {
    const view = mountArchiveForm('ImportRecordsForm', { bookId: 7 });
    t.after(view.stop);
    return view;
}

function chooseFile(view, name) {
    return input(
        view.get('input', { id: 'records-json' }),
        new File(['[]'], name),
    );
}

async function previewFile(view, name = 'records.json') {
    await chooseFile(view, name);
    await click(view.button(previewLabel));
    await view.requests.at(-1).succeed({ importPreview: records });
}

await test('file submission only previews and confirmation imports the same file', async (t) => {
    const view = mountForm(t);
    assert.equal(view.button(previewLabel).props.disabled, true);
    await click(view.button(previewLabel));
    assert.equal(view.requests.length, 0);

    await previewFile(view);
    assert.equal(view.requests[0].endpoint.url, previewUrl);
    assert.match(view.get('ol').textContent, /Арыгінал/);
    assert.equal(view.emitted.length, 0);
    assert.equal(view.requests.length, 1);

    await click(view.button(importLabel));
    assert.equal(view.requests[1].endpoint.url, importUrl);
    assert.equal(view.requests[1].payload.file, view.requests[0].payload.file);
    await view.requests[1].succeed({ importedRecords: 1 });
    assert.deepEqual(view.emitted, [['saved', 1]]);
});

await test('cancelling the preview discards the file without an import request', async (t) => {
    const view = mountForm(t);
    await previewFile(view);

    await click(view.button('Адмяніць'));
    await click(view.button(previewLabel));

    assert.equal(view.requests.length, 1);
    assert.equal(view.button(previewLabel).props.disabled, true);
    assert.equal(view.root.findAll('ol').length, 0);
    assert.deepEqual(view.emitted, [['cancel']]);
});

await test('a different file needs its own successful preview before confirmation', async (t) => {
    const view = mountForm(t);
    await previewFile(view, 'first.json');
    await click(view.button(importLabel));
    await view.requests[1].fail({ file: 'Файл не імпартаваны.' });

    await chooseFile(view, 'second.json');
    await click(view.button(previewLabel));

    assert.equal(view.root.findAll('ol').length, 0);
    assert.equal(view.requests[2].endpoint.url, previewUrl);
    assert.equal(view.requests[2].payload.file.name, 'second.json');
});

await test('failed confirmation requires another preview and pending requests block cancellation and submission', async (t) => {
    const view = mountForm(t);
    await previewFile(view);
    await click(view.button(importLabel));
    await view.requests[1].fail({ file: 'Файл не імпартаваны.' });
    await click(view.button(previewLabel));
    assert.equal(view.requests[2].endpoint.url, previewUrl);
    assert.equal(view.requests[2].payload.file.name, 'records.json');

    assert.equal(view.button('Праверка…').props.disabled, true);
    assert.equal(view.button('Адмяніць').props.disabled, true);
    await click(view.button('Праверка…'));
    await click(view.button('Адмяніць'));
    assert.equal(view.requests.length, 3);
    assert.equal(view.emitted.length, 0);
});
