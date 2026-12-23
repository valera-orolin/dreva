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
        '../../resources/js/components/archive/ParishSelect.vue',
        import.meta.url,
    ),
    'utf8',
);
const { descriptor } = parse(source);
const compiled = ts.transpileModule(
    compileScript(descriptor, { id: 'parish-select-test' }).content,
    {
        compilerOptions: {
            module: ts.ModuleKind.CommonJS,
            target: ts.ScriptTarget.ES2022,
        },
    },
).outputText;
const require = createRequire(import.meta.url);
const parishes = [
    { id: 1, name_be: 'Юравічы' },
    { id: 2, name_be: 'Рэчыца' },
];

function mountSelect(props = {}, initial = []) {
    const module = { exports: {} };
    runInNewContext(compiled, {
        exports: module.exports,
        require(name) {
            if (name === 'vue') return vue;
            if (name === 'reka-ui' || name === '@lucide/vue') return {};
            return require(name);
        },
    });
    const Component = module.exports.default;
    Component.render = () => null;
    const renderer = vue.createRenderer({
        createElement: () => ({}),
        createText: () => ({}),
        createComment: () => ({}),
        insert() {},
        remove() {},
        setText() {},
        setElementText() {},
        patchProp() {},
        parentNode: () => null,
        nextSibling: () => null,
    });
    const selection = vue.ref(initial);
    const app = renderer.createApp({
        render: () =>
            vue.h(Component, {
                id: 'parish',
                parishes,
                ...props,
                modelValue: selection.value,
                'onUpdate:modelValue': (value) => {
                    selection.value = value;
                },
            }),
    });
    app.mount({});
    return {
        selection,
        state: app._instance.subTree.component.setupState,
        stop: () => app.unmount(),
    };
}

await test('multiple parish selection preserves the other selections when one is removed', async (t) => {
    const view = mountSelect();
    t.after(view.stop);
    view.state.updateSelection([1, 2]);
    await vue.nextTick();
    assert.deepEqual(Array.from(view.selection.value), [1, 2]);
    assert.deepEqual(
        Array.from(view.state.selectedParishes, (parish) => parish.name_be),
        ['Юравічы', 'Рэчыца'],
    );

    view.state.removeParish(1);
    await vue.nextTick();
    assert.deepEqual(Array.from(view.selection.value), [2]);
});

await test('single parish selection replaces the old parish and closes the list', async (t) => {
    const view = mountSelect({ multiple: false }, [1]);
    t.after(view.stop);
    view.state.open = true;

    view.state.updateSelection(2);
    await vue.nextTick();

    assert.deepEqual(Array.from(view.selection.value), [2]);
    assert.equal(view.state.open, false);
});

await test('required parish selection uses native validation and updates after removal and external reset', async (t) => {
    const view = mountSelect({ required: true });
    t.after(view.stop);
    let message;
    view.state.control = {
        querySelector: () => ({
            setCustomValidity(value) {
                message = value;
            },
        }),
    };
    await vue.nextTick();
    assert.equal(message, 'Выберыце парафію са спіса.');

    view.state.updateSelection([1]);
    await vue.nextTick();
    assert.equal(message, '');
    view.state.removeParish(1);
    await vue.nextTick();
    assert.equal(message, 'Выберыце парафію са спіса.');

    view.state.updateSelection([2]);
    await vue.nextTick();
    view.selection.value = [];
    await vue.nextTick();
    assert.equal(message, 'Выберыце парафію са спіса.');
    assert.equal(view.state.selectedParishes.length, 0);
});

await test('a disabled selector cannot add or remove a parish', async (t) => {
    const view = mountSelect({ disabled: true }, [1]);
    t.after(view.stop);

    view.state.updateSelection([1, 2]);
    view.state.removeParish(1);
    await vue.nextTick();

    assert.deepEqual(Array.from(view.selection.value), [1]);
});
