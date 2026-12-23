import assert from 'node:assert/strict';
import { readFileSync } from 'node:fs';
import { createRequire } from 'node:module';
import test from 'node:test';
import { runInNewContext } from 'node:vm';
import { compileScript, parse } from '@vue/compiler-sfc';
import ts from 'typescript';
import * as vue from 'vue';

const source = readFileSync(
    new URL(
        '../../resources/js/components/archive/ImportRecordsForm.vue',
        import.meta.url,
    ),
    'utf8',
);
const { descriptor } = parse(source);
const compiled = ts.transpileModule(
    compileScript(descriptor, { id: 'import-records-form-test' }).content,
    {
        compilerOptions: {
            module: ts.ModuleKind.CommonJS,
            target: ts.ScriptTarget.ES2022,
        },
    },
).outputText;
const require = createRequire(import.meta.url);

function mountForm() {
    const requests = [];
    const emitted = [];
    const scope = vue.effectScope();
    const module = { exports: {} };
    runInNewContext(compiled, {
        exports: module.exports,
        require(name) {
            if (name === 'vue') return vue;
            if (name === '@inertiajs/vue3')
                return {
                    useForm(data) {
                        return vue.reactive({
                            ...data,
                            processing: false,
                            errors: {},
                            submit(endpoint, options) {
                                requests.push({
                                    endpoint,
                                    options,
                                    file: this.file,
                                });
                            },
                            reset() {
                                this.file = null;
                            },
                            clearErrors() {
                                this.errors = {};
                            },
                            setError(key, value) {
                                this.errors[key] = value;
                            },
                        });
                    },
                };
            if (name === '@/routes/archive/books')
                return {
                    importPreview: (id) => ({
                        method: 'post',
                        url: `/books/${id}/import/preview`,
                    }),
                    importMethod: (id) => ({
                        method: 'post',
                        url: `/books/${id}/import`,
                    }),
                    show: { url: (id) => `/books/${id}` },
                };
            if (name.startsWith('@/')) return {};
            return require(name);
        },
    });
    const bindings = scope.run(() =>
        module.exports.default.setup(
            { bookId: 7 },
            { expose() {}, emit: (...args) => emitted.push(args) },
        ),
    );
    return { ...bindings, requests, emitted, stop: () => scope.stop() };
}

const records = [
    {
        type: 'death',
        transcription: 'Арыгінал',
        translation: 'Пераклад',
        dates: [],
        source: 'Архіў',
    },
];

await test('file submission only previews and confirmation imports the same file', (t) => {
    const view = mountForm();
    t.after(view.stop);
    view.submit();
    assert.equal(view.requests.length, 0);
    const file = { name: 'records.json' };
    view.selectFile({ target: { files: [file] } });
    view.submit();
    assert.equal(view.requests[0].endpoint.url, '/books/7/import/preview');
    view.requests[0].options.onSuccess({ flash: { importPreview: records } });
    assert.equal(view.preview.value.length, 1);
    assert.equal(view.emitted.length, 0);
    assert.equal(view.requests.length, 1);

    view.submit();
    assert.equal(view.requests[1].endpoint.url, '/books/7/import');
    assert.equal(view.requests[1].file, view.requests[0].file);
    view.requests[1].options.onSuccess({ flash: { importedRecords: 1 } });
    assert.deepEqual(view.emitted, [['saved', 1]]);
});

await test('cancelling the preview discards the file without an import request', (t) => {
    const view = mountForm();
    t.after(view.stop);
    view.selectFile({ target: { files: [{ name: 'records.json' }] } });
    view.submit();
    view.requests[0].options.onSuccess({ flash: { importPreview: records } });

    view.cancel();
    view.submit();

    assert.equal(view.requests.length, 1);
    assert.equal(view.form.file, null);
    assert.equal(view.preview.value, null);
    assert.deepEqual(view.emitted, [['cancel']]);
});

await test('a different file needs its own successful preview before confirmation', (t) => {
    const view = mountForm();
    t.after(view.stop);
    view.selectFile({ target: { files: [{ name: 'first.json' }] } });
    view.submit();
    view.requests[0].options.onSuccess({ flash: { importPreview: records } });

    view.selectFile({ target: { files: [{ name: 'second.json' }] } });
    view.submit();

    assert.equal(view.preview.value, null);
    assert.equal(view.requests[1].endpoint.url, '/books/7/import/preview');
    assert.equal(view.requests[1].file.name, 'second.json');
});

await test('failed confirmation requires another preview and pending requests block cancellation and submission', (t) => {
    const view = mountForm();
    t.after(view.stop);
    view.selectFile({ target: { files: [{ name: 'records.json' }] } });
    view.submit();
    view.requests[0].options.onSuccess({ flash: { importPreview: records } });
    view.submit();
    view.requests[1].options.onError();
    view.submit();
    assert.equal(view.requests[2].endpoint.url, '/books/7/import/preview');

    view.form.processing = true;
    view.submit();
    view.cancel();
    assert.equal(view.requests.length, 3);
    assert.equal(view.emitted.length, 0);
    assert.equal(view.form.file.name, 'records.json');
});
