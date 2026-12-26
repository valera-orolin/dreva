import { defineComponent, h, inject, provide } from 'vue';

const combobox = Symbol('Combobox');
const passthrough = (_props, { slots }) => slots.default?.();
const ComboboxRoot = defineComponent({
    props: ['modelValue', 'open', 'multiple', 'disabled'],
    emits: ['update:open', 'update:modelValue'],
    setup(props, { emit, slots }) {
        provide(combobox, {
            props,
            toggle: () => emit('update:open', !props.open),
            select: (value) =>
                emit(
                    'update:modelValue',
                    props.multiple ? [...props.modelValue, value] : value,
                ),
        });
        return () => h('div', slots.default?.());
    },
});

const ComboboxContent = defineComponent({
    inheritAttrs: false,
    setup(_props, { slots }) {
        const control = inject(combobox);
        return () => (control.props.open ? h('div', slots.default?.()) : null);
    },
});

const ComboboxTrigger = defineComponent({
    setup(_props, { slots }) {
        const control = inject(combobox);
        return () =>
            h(
                'button',
                { type: 'button', onClick: control.toggle },
                slots.default?.(),
            );
    },
});

const ComboboxItem = defineComponent({
    props: ['value'],
    setup(props, { slots }) {
        const control = inject(combobox);
        return () =>
            h(
                'button',
                { type: 'button', onClick: () => control.select(props.value) },
                slots.default?.(),
            );
    },
});

export const comboboxStubs = {
    ComboboxAnchor: passthrough,
    ComboboxContent,
    ComboboxEmpty: () => null,
    ComboboxInput: defineComponent({
        props: ['displayValue'],
        setup: () => () => h('input'),
    }),
    ComboboxItem,
    ComboboxItemIndicator: () => null,
    ComboboxPortal: passthrough,
    ComboboxRoot,
    ComboboxTrigger,
    ComboboxViewport: passthrough,
};
