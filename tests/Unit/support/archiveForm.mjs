import { defineComponent, h, nextTick, reactive } from 'vue';
import { mountVue } from './mountVue.mjs';

const bookUrl = (book) => `/archive/books/${book}`;
const materialUrl = (material) => `/archive/materials/${material}`;
const recordUrl = ({ book, record }) => `${bookUrl(book)}/records/${record}`;
const householdUrl = ({ material, record }) =>
    `${materialUrl(material)}/households/${record}`;
const post = (url) => ({ method: 'post', url });
const patch = (url) => ({ method: 'patch', url });

export const archiveRoutes = {
    '@/routes/archive/books': {
        show: { url: bookUrl },
        importPreview: (book) => post(`${bookUrl(book)}/import/preview`),
        importMethod: (book) => post(`${bookUrl(book)}/import`),
    },
    '@/routes/archive/materials': { show: { url: materialUrl } },
    '@/routes/archive/records': {
        show: { url: recordUrl },
        store: (book) => post(`${bookUrl(book)}/records`),
        update: (params) => patch(recordUrl(params)),
    },
    '@/routes/archive/households': {
        show: { url: householdUrl },
        store: (material) => post(`${materialUrl(material)}/households`),
        update: (params) => patch(householdUrl(params)),
    },
};

const Button = defineComponent({
    props: ['variant', 'size'],
    setup(_props, { slots }) {
        return () => h('button', slots.default?.());
    },
});

const Input = defineComponent({
    props: ['modelValue'],
    emits: ['update:modelValue'],
    setup(props, { emit }) {
        return () =>
            h('input', {
                value: props.modelValue,
                onInput: (event) =>
                    emit('update:modelValue', event.target.value),
            });
    },
});

const icon = () => h('svg');

function formAdapter(requests) {
    return {
        useForm(initial) {
            let transform = (data) => data;
            return reactive({
                ...initial,
                processing: false,
                errors: {},
                get hasErrors() {
                    return Object.keys(this.errors).length > 0;
                },
                transform(callback) {
                    transform = callback;
                    return this;
                },
                submit(endpoint, options) {
                    this.processing = true;
                    const data = Object.fromEntries(
                        Object.keys(initial).map((key) => [key, this[key]]),
                    );
                    requests.push({
                        endpoint,
                        payload: { ...transform(data) },
                        succeed: async (flash) => {
                            this.processing = false;
                            this.clearErrors();
                            await options.onSuccess?.({ flash });
                            await nextTick();
                        },
                        fail: async (errors) => {
                            this.processing = false;
                            this.errors = errors;
                            await options.onError?.(errors);
                            await nextTick();
                        },
                        loseConnection: async () => {
                            this.processing = false;
                            const handled = options.onNetworkError?.();
                            await nextTick();
                            return handled;
                        },
                    });
                },
                reset() {
                    Object.assign(this, initial);
                },
                clearErrors() {
                    this.errors = {};
                },
                setError(key, value) {
                    this.errors[key] = value;
                },
                defaults() {},
            });
        },
    };
}

export function mountArchiveForm(name, props) {
    const requests = [];
    const emitted = [];
    const view = mountVue(
        `resources/js/components/archive/${name}.vue`,
        {
            ...props,
            onSaved: (...values) => emitted.push(['saved', ...values]),
            onCancel: () => emitted.push(['cancel']),
        },
        {
            ...archiveRoutes,
            '@inertiajs/vue3': formAdapter(requests),
            '@lucide/vue': { X: icon },
            '@/components/ui/button': { Button },
            '@/components/ui/input': { Input },
            '@/components/ui/label': { Label: 'label' },
            '@/components/ui/dialog': {
                DialogClose: (_props, { slots }) => slots.default?.(),
            },
        },
    );

    return { ...view, requests, emitted };
}
