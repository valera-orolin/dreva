import assert from 'node:assert/strict';
import test from 'node:test';
import { mountArchiveForm } from './support/archiveForm.mjs';
import { click, input } from './support/mountVue.mjs';

const continuationLabel = 'Захаваць і дадаць наступны';
const books = [
    { id: 1, year: 1810 },
    { id: 2, year: 1811 },
    { id: 3, year: 1812 },
];
const materials = [
    { id: 1, year: 1810 },
    { id: 2, year: 1811 },
    { id: 3, year: 1812 },
];

function mountForm(t, props = {}) {
    const view = mountArchiveForm('RecordForm', {
        source: 'metric',
        parentId: 1,
        books,
        materials,
        ...props,
    });
    t.after(view.stop);
    return view;
}

function transcription(view) {
    return view.get('textarea', { id: 'text-transcription' });
}

function selectParent(view, revision, value) {
    return input(
        view.get('select', {
            id: revision ? 'record-material' : 'record-book',
        }),
        value,
    );
}

for (const revision of [false, true]) {
    const source = revision ? 'revision' : 'metric';
    const parentField = revision ? 'revision_material_id' : 'metric_book_id';
    const saveLabel = revision ? 'Захаваць двор' : 'Захаваць акт';
    const collection = revision
        ? '/archive/materials/1/households'
        : '/archive/books/1/records';

    await test(`confirmed ${revision ? 'household' : 'act'} continuation prepares an empty text form with saved defaults`, async (t) => {
        const view = mountForm(t, { source });
        if (revision) {
            await input(view.get('input', { id: 'household-number' }), '14');
        } else {
            await input(
                view.get('select', { id: 'record-kind' }),
                'BirthBaptism',
            );
        }
        await input(transcription(view), 'Original');
        await input(
            view.get('textarea', { id: 'text-translation' }),
            'Translation',
        );
        await input(view.get('input', { id: 'citation' }), 'Old citation');
        await input(
            view.get('textarea', { id: 'record-note' }),
            'Private note',
        );
        await click(view.button(continuationLabel));
        await view.requests[0].fail({
            duplicate: '/archive/books/1/records/4',
        });
        await input(view.get('input', { type: 'checkbox' }), true);

        await click(view.button(continuationLabel));
        const request = view.requests[1];
        assert.deepEqual(request.endpoint, { method: 'post', url: collection });
        assert.equal(request.payload[parentField], 1);
        assert.equal(
            Object.hasOwn(
                request.payload,
                revision ? 'metric_book_id' : 'revision_material_id',
            ),
            false,
        );
        assert.equal(
            Object.hasOwn(
                request.payload,
                revision ? 'dates' : 'household_number',
            ),
            false,
        );
        assert.equal(request.payload.save_and_continue, true);
        assert.equal(request.payload.confirm_duplicate, true);
        assert.equal(transcription(view).value, 'Original');

        const saved = {
            metric_book_id: revision ? null : 2,
            revision_material_id: revision ? 2 : null,
            record_kind: revision ? 'RevisionHousehold' : 'DeathBurial',
            dates: revision
                ? []
                : [
                      { event: 'Death', year: 1810, month: null, day: null },
                      { event: 'Burial', year: null, month: 7, day: 12 },
                  ],
            citation: 'Saved citation',
        };
        await request.succeed({ nextArchiveRecord: saved });
        assert.equal(transcription(view).value, '');
        assert.equal(
            view.get('textarea', { id: 'text-translation' }).value,
            '',
        );
        assert.equal(view.get('textarea', { id: 'record-note' }).value, '');
        assert.equal(
            view.get('input', { id: 'citation' }).value,
            'Saved citation',
        );
        assert.equal(view.root.activeElement, transcription(view));
        assert.deepEqual(view.emitted, []);
        if (revision)
            assert.equal(
                view.get('input', { id: 'household-number' }).value,
                '',
            );

        await input(transcription(view), 'Next');
        await click(view.button(continuationLabel));
        const next = view.requests[2];
        assert.equal(next.payload[parentField], 2);
        assert.equal(next.payload.record_kind, saved.record_kind);
        assert.equal(next.payload.confirm_duplicate, false);
        if (!revision)
            assert.deepEqual(
                JSON.parse(JSON.stringify(next.payload.dates)),
                saved.dates,
            );

        await next.succeed({
            nextArchiveRecord: { ...saved, dates: [], citation: null },
        });
        assert.equal(view.get('input', { id: 'citation' }).value, '');
        assert.equal(view.root.findAll('input', { id: 'year-0' }).length, 0);
    });

    await test(`${revision ? 'household' : 'act'} recovery keeps both submitted locations for a move`, async (t) => {
        const view = mountForm(t, {
            source,
            record: {
                id: 4,
                record_kind: revision ? 'RevisionHousehold' : 'Marriage',
                texts: { transcription: 'Original' },
                dates: [],
            },
        });
        await selectParent(view, revision, 2);
        await click(view.button(saveLabel));
        const request = view.requests[0];
        await request.loseConnection();
        await selectParent(view, revision, 3);

        const originalUrl = `${collection}/4`;
        const targetUrl = revision
            ? '/archive/materials/2/households/4'
            : '/archive/books/2/records/4';
        assert.deepEqual(request.endpoint, {
            method: 'patch',
            url: originalUrl,
        });
        assert.equal(request.payload[parentField], 2);
        assert.deepEqual(
            view
                .get('div', { role: 'alert' })
                .findAll('a')
                .map((link) => link.props.href),
            [originalUrl, targetUrl],
        );
    });
}

await test('network uncertainty keeps input and blocks another submission until checked', async (t) => {
    const view = mountForm(t);
    await input(transcription(view), 'Keep this');
    await click(view.button(continuationLabel));
    assert.equal(await view.requests[0].loseConnection(), false);

    assert.equal(transcription(view).value, 'Keep this');
    assert.equal(view.button(continuationLabel).props.disabled, true);
    await click(view.button(continuationLabel));
    assert.equal(view.requests.length, 1);
    assert.equal(
        view.get('div', { role: 'alert' }).findAll('a')[0].props.href,
        '/archive/books/1',
    );
    assert.deepEqual(view.emitted, []);

    await click(view.button('Захаваны стан перачытаны'));
    await click(view.button(continuationLabel));
    assert.equal(view.requests.length, 2);
});

await test('ordinary save and existing-record edits keep their saved event', async (t) => {
    const view = mountForm(t, {
        record: { id: 4, record_kind: 'Marriage', texts: {}, dates: [] },
    });
    await input(transcription(view), 'Keep this');
    await click(view.button('Захаваць акт'));

    const request = view.requests[0];
    assert.equal(request.payload.save_and_continue, false);
    await request.succeed({});
    assert.equal(transcription(view).value, 'Keep this');
    assert.deepEqual(view.emitted, [['saved']]);
});

await test('continuation without saved defaults keeps the draft open', async (t) => {
    const view = mountForm(t);
    await input(transcription(view), 'Keep this');

    await click(view.button(continuationLabel));
    await view.requests[0].succeed({});

    assert.equal(transcription(view).value, 'Keep this');
    assert.match(
        view.get('div', { role: 'alert' }).textContent,
        /Праверце захаваны стан/,
    );
    assert.deepEqual(view.emitted, []);
});
