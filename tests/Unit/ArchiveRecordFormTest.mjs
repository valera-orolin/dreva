import assert from 'node:assert/strict';
import { readFileSync } from 'node:fs';
import test from 'node:test';
import { createRequire } from 'node:module';
import { runInNewContext } from 'node:vm';
import { compileScript, parse } from '@vue/compiler-sfc';
import ts from 'typescript';
import * as vue from 'vue';

const source = readFileSync(
    new URL(
        '../../resources/js/components/archive/RecordForm.vue',
        import.meta.url,
    ),
    'utf8',
);
const { descriptor } = parse(source);
const compiled = ts.transpileModule(
    compileScript(descriptor, { id: 'record-form-test' }).content,
    {
        compilerOptions: {
            module: ts.ModuleKind.CommonJS,
            target: ts.ScriptTarget.ES2022,
        },
    },
).outputText;
const compiledSave = ts.transpileModule(
    readFileSync(
        new URL(
            '../../resources/js/composables/useArchiveRecordSave.ts',
            import.meta.url,
        ),
        'utf8',
    ),
    {
        compilerOptions: {
            module: ts.ModuleKind.CommonJS,
            target: ts.ScriptTarget.ES2022,
        },
    },
).outputText;
const require = createRequire(import.meta.url);

function mountForm(props = { source: 'metric', parentId: 1 }) {
    let pending;
    const emitted = [];
    const scope = vue.effectScope();
    const metricRecordUrl = ({ book, record }) =>
        `/archive/books/${book}/records/${record}`;
    const householdUrl = ({ material, record }) =>
        `/archive/materials/${material}/households/${record}`;
    const routes = {
        books: { show: { url: (id) => `/archive/books/${id}` } },
        materials: { show: { url: (id) => `/archive/materials/${id}` } },
        records: {
            show: { url: metricRecordUrl },
            store: (id) => ({
                method: 'post',
                url: `/archive/books/${id}/records`,
            }),
            update: (params) => ({
                method: 'patch',
                url: metricRecordUrl(params),
            }),
        },
        households: {
            show: { url: householdUrl },
            store: (id) => ({
                method: 'post',
                url: `/archive/materials/${id}/households`,
            }),
            update: (params) => ({
                method: 'patch',
                url: householdUrl(params),
            }),
        },
    };
    const imports = {
        require(name) {
            if (name === 'vue') return vue;
            if (name === '@inertiajs/vue3')
                return {
                    useForm(data) {
                        const form = vue.reactive({
                            ...data,
                            errors: {},
                            processing: false,
                            transform(callback) {
                                this.transformData = callback;
                                return this;
                            },
                            submit(endpoint, options) {
                                pending = {
                                    endpoint,
                                    options,
                                    payload: this.transformData(
                                        vue.toRaw(this),
                                    ),
                                };
                            },
                            clearErrors() {
                                this.errors = {};
                            },
                            setError(key, value) {
                                this.errors[key] = value;
                            },
                            defaults() {},
                        });
                        return form;
                    },
                };
            if (name.startsWith('@/routes/archive/'))
                return routes[name.split('/').at(-1)];
            if (name === '@/composables/useArchiveRecordSave') return save;
            if (name.startsWith('@/') || name === '@lucide/vue') return {};
            return require(name);
        },
    };
    const save = {};
    runInNewContext(compiledSave, { exports: save, ...imports });
    const component = {};
    runInNewContext(compiled, { exports: component, ...imports });
    const bindings = scope.run(() =>
        component.default.setup(props, {
            expose() {},
            emit: (...args) => emitted.push(args),
        }),
    );
    function submit(continuation = true) {
        bindings.submit({
            submitter: {
                getAttribute: () => (continuation ? 'continue' : null),
            },
        });
        return pending;
    }
    return { ...bindings, submit, emitted, stop: () => scope.stop() };
}

for (const revision of [false, true]) {
    await test(`confirmed ${revision ? 'household' : 'act'} continuation prepares an empty text form with saved defaults`, async (t) => {
        const view = mountForm({
            source: revision ? 'revision' : 'metric',
            parentId: 1,
        });
        t.after(view.stop);
        Object.assign(view.form, {
            record_kind: revision ? 'RevisionHousehold' : 'BirthBaptism',
            texts: { transcription: 'Original', translation: 'Translation' },
            citation: 'Old citation',
            note: 'Private note',
            household_number: '14',
            confirm_duplicate: true,
        });
        await vue.nextTick();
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
        const request = view.submit();
        assert.deepEqual(request.endpoint, {
            method: 'post',
            url: revision
                ? '/archive/materials/1/households'
                : '/archive/books/1/records',
        });
        assert.equal(
            request.payload[
                revision ? 'revision_material_id' : 'metric_book_id'
            ],
            1,
        );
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
        assert.equal(view.form.texts.transcription, 'Original');
        await request.options.onSuccess({
            flash: { nextArchiveRecord: saved },
        });
        assert.deepEqual(JSON.parse(JSON.stringify(view.form.texts)), {
            transcription: '',
            translation: '',
        });
        assert.deepEqual(
            JSON.parse(JSON.stringify(view.form.dates)),
            saved.dates,
        );
        assert.equal(view.form.record_kind, saved.record_kind);
        assert.equal(view.form.citation, saved.citation);
        assert.equal(
            view.form[revision ? 'revision_material_id' : 'metric_book_id'],
            2,
        );
        for (const key of ['note', 'household_number'])
            assert.equal(view.form[key], '');
        assert.equal(view.form.confirm_duplicate, false);
        assert.equal(
            view.emitted.some(([event]) => event === 'saved'),
            false,
        );
        view.form.texts.transcription = 'Next';
        await view.submit().options.onSuccess({
            flash: {
                nextArchiveRecord: { ...saved, dates: [], citation: null },
            },
        });
        assert.deepEqual(JSON.parse(JSON.stringify(view.form.dates)), []);
        assert.equal(view.form.citation, '');
    });

    await test(`${revision ? 'household' : 'act'} recovery keeps both submitted locations for a move`, (t) => {
        const view = mountForm({
            source: revision ? 'revision' : 'metric',
            parentId: 1,
            record: {
                id: 4,
                record_kind: revision ? 'RevisionHousehold' : 'Marriage',
                texts: {},
                dates: [],
            },
        });
        t.after(view.stop);
        const parentField = revision
            ? 'revision_material_id'
            : 'metric_book_id';
        view.form[parentField] = 2;

        const request = view.submit();
        request.options.onNetworkError();
        view.form[parentField] = 3;

        const originalUrl = revision
            ? '/archive/materials/1/households/4'
            : '/archive/books/1/records/4';
        const targetUrl = revision
            ? '/archive/materials/2/households/4'
            : '/archive/books/2/records/4';
        assert.deepEqual(request.endpoint, {
            method: 'patch',
            url: originalUrl,
        });
        assert.equal(request.payload[parentField], 2);
        assert.equal(view.currentRecordUrl.value, originalUrl);
        assert.deepEqual(
            Array.from(view.recoveryLinks.value, ({ url }) => url),
            [originalUrl, targetUrl],
        );
    });
}

await test('network uncertainty keeps input and blocks another submission until checked', (t) => {
    const view = mountForm();
    t.after(view.stop);
    view.form.texts.transcription = 'Keep this';
    const request = view.submit();
    assert.equal(request.options.onNetworkError(), false);
    assert.equal(view.form.texts.transcription, 'Keep this');
    assert.equal(view.uncertain.value, true);
    assert.equal(view.submit(), request);
    assert.deepEqual(
        Array.from(view.recoveryLinks.value, ({ url }) => url),
        ['/archive/books/1'],
    );
    assert.equal(
        view.emitted.some(([event]) => event === 'saved'),
        false,
    );
});

await test('ordinary save and existing-record edits keep their saved event', async (t) => {
    const view = mountForm({
        source: 'metric',
        parentId: 1,
        record: { id: 4, record_kind: 'Marriage', texts: {}, dates: [] },
    });
    t.after(view.stop);
    view.form.texts.transcription = 'Keep this';
    const request = view.submit();
    assert.equal(request.payload.save_and_continue, false);
    await request.options.onSuccess({ flash: {} });
    assert.equal(view.form.texts.transcription, 'Keep this');
    assert.equal(
        view.emitted.some(([event]) => event === 'saved'),
        true,
    );
});

await test('continuation without saved defaults keeps the draft open', async (t) => {
    const view = mountForm();
    t.after(view.stop);
    view.form.texts.transcription = 'Keep this';

    await view.submit().options.onSuccess({ flash: {} });

    assert.equal(view.form.texts.transcription, 'Keep this');
    assert.match(view.form.errors.citation, /Праверце захаваны стан/);
    assert.equal(
        view.emitted.some(([event]) => event === 'saved'),
        false,
    );
});
