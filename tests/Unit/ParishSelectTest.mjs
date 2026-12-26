import assert from 'node:assert/strict';
import test from 'node:test';
import { nextTick, ref } from 'vue';
import { comboboxStubs } from './support/combobox.mjs';
import { click, mountVue } from './support/mountVue.mjs';

const parishes = [
    { id: 1, name_be: 'Юравічы' },
    { id: 2, name_be: 'Рэчыца' },
];
const icon = () => null;

function mountSelect(t, props = {}, initial = []) {
    const selection = ref(initial);
    const view = mountVue(
        'resources/js/components/archive/ParishSelect.vue',
        {
            id: 'parish',
            parishes,
            ...props,
            get modelValue() {
                return selection.value;
            },
            'onUpdate:modelValue': (value) => {
                selection.value = value;
            },
        },
        {
            '@lucide/vue': { Check: icon, ChevronDown: icon, X: icon },
            'reka-ui': comboboxStubs,
        },
    );
    t.after(view.stop);
    return { ...view, selection };
}

const toggle = (view) =>
    view.get('button', { 'aria-label': 'Паказаць парафіі' });
const remove = (view, name) =>
    view.get('button', { 'aria-label': `Прыбраць парафію ${name}` });

await test('multiple parish selection preserves the other selections when one is removed', async (t) => {
    const view = mountSelect(t);
    await click(toggle(view));
    await click(view.button('Юравічы'));
    await click(view.button('Рэчыца'));
    assert.deepEqual(Array.from(view.selection.value), [1, 2]);

    await click(remove(view, 'Юравічы'));
    assert.deepEqual(Array.from(view.selection.value), [2]);
    assert.equal(
        view.root.findAll('button', {
            'aria-label': 'Прыбраць парафію Юравічы',
        }).length,
        0,
    );
    assert.ok(remove(view, 'Рэчыца'));
});

await test('single parish selection replaces the old parish and closes the list', async (t) => {
    const view = mountSelect(t, { multiple: false }, [1]);
    await click(toggle(view));

    await click(view.button('Рэчыца'));

    assert.deepEqual(Array.from(view.selection.value), [2]);
    assert.equal(
        view.root
            .findAll('button')
            .some((button) => button.textContent.trim() === 'Рэчыца'),
        false,
    );
    assert.ok(remove(view, 'Рэчыца'));
});

await test('required parish selection updates input validity after selection, removal, and external reset', async (t) => {
    const view = mountSelect(t, { required: true });
    const field = view.get('input', { id: 'parish' });
    const requiredMessage = 'Выберыце парафію са спіса.';
    assert.equal(field.validationMessage, requiredMessage);
    await click(toggle(view));

    await click(view.button('Юравічы'));
    assert.equal(field.validationMessage, '');
    await click(remove(view, 'Юравічы'));
    assert.equal(field.validationMessage, requiredMessage);

    await click(view.button('Рэчыца'));
    view.selection.value = [];
    await nextTick();
    assert.equal(field.validationMessage, requiredMessage);
    assert.equal(
        view.root.findAll('button', { 'aria-label': 'Прыбраць парафію Рэчыца' })
            .length,
        0,
    );
});

await test('a disabled selector cannot add or remove a parish', async (t) => {
    const view = mountSelect(t, { disabled: true }, [1]);
    const removeButton = remove(view, 'Юравічы');

    assert.equal(toggle(view).props.disabled, true);
    assert.equal(removeButton.props.disabled, true);
    await click(toggle(view));
    await click(removeButton);

    assert.deepEqual(Array.from(view.selection.value), [1]);
    assert.equal(
        view.root
            .findAll('button')
            .some((button) => button.textContent.trim() === 'Рэчыца'),
        false,
    );
});
