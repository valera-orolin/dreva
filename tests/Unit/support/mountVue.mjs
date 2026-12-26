import assert from 'node:assert/strict';
import { existsSync, readFileSync } from 'node:fs';
import { createRequire } from 'node:module';
import { resolve } from 'node:path';
import { fileURLToPath } from 'node:url';
import { runInNewContext } from 'node:vm';
import { compileScript, compileTemplate, parse } from '@vue/compiler-sfc';
import ts from 'typescript';
import * as vue from 'vue';

const rootPath = fileURLToPath(new URL('../../../', import.meta.url));
const compiled = new Map();
const require = createRequire(import.meta.url);

function compile(filename) {
    if (!compiled.has(filename)) {
        const source = readFileSync(filename, 'utf8');
        let script = source;
        if (filename.endsWith('.vue')) {
            const { descriptor, errors } = parse(source, { filename });
            assert.deepEqual(errors, []);
            const compilerOptions = { hoistStatic: false };
            if (descriptor.script || descriptor.scriptSetup) {
                script = compileScript(descriptor, {
                    id: filename,
                    inlineTemplate: true,
                    templateOptions: { compilerOptions },
                }).content;
            } else {
                const template = compileTemplate({
                    id: filename,
                    filename,
                    source: descriptor.template.content,
                    compilerOptions,
                });
                assert.deepEqual(template.errors, []);
                script = `${template.code}\nexport default { render };`;
            }
        }
        compiled.set(
            filename,
            ts.transpileModule(script, {
                compilerOptions: {
                    module: ts.ModuleKind.CommonJS,
                    target: ts.ScriptTarget.ES2022,
                },
            }).outputText,
        );
    }
    return compiled.get(filename);
}

export function loadVueModule(path, stubs = {}) {
    const modules = new Map();

    function load(filename) {
        if (modules.has(filename)) return modules.get(filename);
        const exports = {};
        modules.set(filename, exports);
        runInNewContext(compile(filename), {
            exports,
            require(name) {
                if (Object.hasOwn(stubs, name)) return stubs[name];
                if (name === 'vue') return vue;
                if (name.startsWith('@/')) {
                    const target = resolve(
                        rootPath,
                        'resources/js',
                        name.slice(2),
                    );
                    const source = [
                        target,
                        `${target}.ts`,
                        `${target}/index.ts`,
                    ].find(
                        (candidate) =>
                            /\.(ts|vue)$/.test(candidate) &&
                            existsSync(candidate),
                    );
                    assert.ok(
                        source,
                        `Cannot resolve ${name} from ${filename}`,
                    );
                    return load(source);
                }
                return require(name);
            },
        });
        return exports;
    }

    return load(resolve(rootPath, path));
}

class TestNode extends EventTarget {
    constructor(tag, text = '') {
        super();
        this.tag = tag;
        this.tagName = tag.toUpperCase();
        this.text = text;
        this.props = {};
        this.children = [];
        this.parent = null;
        this.value = '';
        this.validationMessage = '';
    }

    get textContent() {
        return (
            this.text + this.children.map((child) => child.textContent).join('')
        );
    }

    get options() {
        return this.findAll('option');
    }

    get selectedIndex() {
        return this.options.findIndex((option) => option.selected);
    }

    set selectedIndex(index) {
        this.options.forEach((option, position) => {
            option.selected = position === index;
        });
    }

    getAttribute(name) {
        const value = this.props[name];
        return value == null ? null : String(value);
    }

    findAll(tag, attrs = {}) {
        return this.children.flatMap((child) => {
            const matches =
                child.tag === tag &&
                Object.entries(attrs).every(
                    ([name, value]) => child.props[name] === value,
                );
            return [...(matches ? [child] : []), ...child.findAll(tag, attrs)];
        });
    }

    querySelector(selector) {
        if (selector.startsWith('#')) {
            const id = selector.slice(1);
            return (
                this.children.find((child) => child.props.id === id) ??
                this.children
                    .map((child) => child.querySelector(selector))
                    .find(Boolean) ??
                null
            );
        }
        return this.findAll(selector)[0] ?? null;
    }

    getRootNode() {
        return this.parent?.getRootNode() ?? this;
    }

    setCustomValidity(message) {
        this.validationMessage = message;
    }

    focus() {
        this.getRootNode().activeElement = this;
    }
}

function remove(node) {
    if (!node.parent) return;
    const siblings = node.parent.children;
    siblings.splice(siblings.indexOf(node), 1);
    node.parent = null;
}

const renderer = vue.createRenderer({
    createElement: (tag) => new TestNode(tag),
    createText: (text) => new TestNode('#text', text),
    createComment: () => new TestNode('#comment'),
    setText(node, text) {
        node.text = text;
    },
    setElementText(node, text) {
        node.children.forEach((child) => {
            child.parent = null;
        });
        node.children = [];
        node.text = text;
    },
    insert(node, parent, anchor) {
        remove(node);
        const index = anchor
            ? parent.children.indexOf(anchor)
            : parent.children.length;
        parent.children.splice(index, 0, node);
        node.parent = parent;
    },
    remove,
    parentNode: (node) => node.parent,
    nextSibling(node) {
        const siblings = node.parent?.children;
        return siblings?.[siblings.indexOf(node) + 1] ?? null;
    },
    patchProp(node, key, previous, value) {
        node.props[key] = value;
        if (/^on[A-Z]/.test(key)) {
            const event = key.slice(2).toLowerCase();
            if (previous) node.removeEventListener(event, previous);
            if (value) node.addEventListener(event, value);
        } else if (['type', 'value', 'multiple', 'checked'].includes(key)) {
            node[key] = value;
            if (key === 'value') node._value = value;
        }
    },
});

export function mountVue(path, props, stubs) {
    // Vue's native v-model directives inspect the root and element properties.
    globalThis.Document ??= class Document {};
    globalThis.ShadowRoot ??= class ShadowRoot {};
    const component = loadVueModule(path, stubs).default;
    const root = new TestNode('#root');
    const app = renderer.createApp({
        render: () => vue.h(component, { ...props }),
    });
    app.config.errorHandler = (error) => {
        throw error;
    };
    app.mount(root);

    return {
        root,
        get(tag, attrs) {
            const node = root.findAll(tag, attrs)[0];
            assert.ok(node, `Expected ${tag} ${JSON.stringify(attrs ?? {})}`);
            return node;
        },
        button(label) {
            const node = root
                .findAll('button')
                .find((button) => button.textContent.trim() === label);
            assert.ok(node, `Expected button ${label}`);
            return node;
        },
        stop: () => app.unmount(),
    };
}

function submit(form, submitter) {
    const event = new Event('submit', { cancelable: true });
    Object.defineProperty(event, 'submitter', { value: submitter });
    form.dispatchEvent(event);
}

export async function click(button) {
    if (button.props.disabled) return;
    const clicked = button.dispatchEvent(
        new Event('click', { cancelable: true }),
    );
    if (
        clicked &&
        button.tag === 'button' &&
        (button.type ?? 'submit') === 'submit'
    ) {
        let form = button.parent;
        while (form && form.tag !== 'form') form = form.parent;
        if (form) submit(form, button);
    }
    await vue.nextTick();
}

export async function input(node, value) {
    if (node.tag === 'select') {
        node.selectedIndex = node.options.findIndex(
            (option) => option.value === value,
        );
        node.dispatchEvent(new Event('change'));
    } else if (node.type === 'file') {
        node.files = [value];
        node.dispatchEvent(new Event('change'));
    } else if (node.type === 'checkbox') {
        node.checked = value;
        node.dispatchEvent(new Event('change'));
    } else {
        node.value = value;
        node.dispatchEvent(new Event('input'));
    }
    await vue.nextTick();
}
