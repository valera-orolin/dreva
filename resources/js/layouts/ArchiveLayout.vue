<script setup lang="ts">
import { Link, usePage } from '@inertiajs/vue3';
import DrevaBrand from '@/components/DrevaBrand.vue';
import { index as allParishes } from '@/routes/archive/parishes';
import { computed, watch } from 'vue';
import {
    rememberArchiveList,
    useArchiveNavigation,
} from '@/composables/useArchiveNavigation';
import { logout } from '@/routes';
import type {
    ArchiveRecord,
    Book,
    Parish,
    RevisionMaterial,
    Settlement,
} from '@/types/archive';
const page = usePage();
const {
    parish,
    surnameDirectory,
    surnameList,
    directory,
    bookList,
    bookPage,
    settlementList,
    settlementPage,
    materialList,
    materialPage,
    parishPage,
} = useArchiveNavigation();
watch(
    () => page.url,
    (url) => {
        const book = page.props.book as Book | undefined;
        const settlement = page.props.settlement as Settlement | undefined;
        const material = page.props.material as RevisionMaterial | undefined;
        rememberArchiveList(page.component, url, {
            parishId:
                (page.props.parish as Parish | undefined)?.id ??
                book?.parish_id,
            bookId: book?.id,
            settlementId: settlement?.id ?? material?.settlement_id,
            materialId: material?.id,
        });
    },
    { immediate: true },
);
const book = computed(() => page.props.book as Book | undefined);
const settlement = computed(() => {
    const current = page.props.settlement as Settlement | undefined;
    const material = page.props.material as RevisionMaterial | undefined;
    return current ?? material?.settlement;
});
const material = computed(
    () => page.props.material as RevisionMaterial | undefined,
);
const record = computed(() => page.props.record as ArchiveRecord | undefined);
const isMetricContext = computed(
    () =>
        Boolean(book.value) ||
        page.component === 'archive/Books' ||
        page.component === 'archive/Book',
);
const isRevisionContext = computed(
    () =>
        Boolean(settlement.value) ||
        page.component === 'archive/Settlements' ||
        page.component === 'archive/Settlement' ||
        page.component === 'archive/Materials' ||
        page.component === 'archive/Material',
);
const materialTitle = computed(() => {
    const current = material.value;
    if (!current) return '';
    const year = current.year === null ? 'год невядомы' : `${current.year} год`;
    return year;
});
const parent = computed(() => {
    if (page.component === 'archive/Surname')
        return {
            href: parish.value
                ? surnameList(parish.value.id)
                : surnameDirectory(),
            label: 'Да спіса прозвішчаў',
        };
    if (page.component === 'archive/ParishSurnames' && parish.value)
        return { href: parishPage(parish.value.id), label: 'Да парафіі' };
    if (record.value?.metric_book_id && book.value)
        return { href: bookPage(book.value.id), label: 'Да кнігі' };
    if (record.value?.revision_material_id && material.value)
        return {
            href: materialPage(material.value.id),
            label: 'Да рэвізскай казкі',
        };
    if (material.value && settlement.value)
        return {
            href: materialList(settlement.value.id),
            label: 'Да рэвізскіх казак',
        };
    if (page.component === 'archive/Materials' && settlement.value)
        return {
            href: settlementPage(settlement.value.id),
            label: 'Да населенага пункта',
        };
    if (page.component === 'archive/Settlement' && settlement.value)
        return {
            href: settlementList(settlement.value.parish_id),
            label: 'Да населеных пунктаў',
        };
    if (page.component === 'archive/Settlements' && parish.value)
        return { href: parishPage(parish.value.id), label: 'Да парафіі' };
    if (book.value)
        return { href: bookList(book.value.parish_id), label: 'Да спіса кніг' };
    if (page.component === 'archive/Books' && parish.value)
        return { href: parishPage(parish.value.id), label: 'Да парафіі' };
    if (parish.value)
        return { href: directory.value, label: 'Да спіса парафій' };
    return null;
});
</script>
<template>
    <div lang="be" class="archive-shell min-h-screen">
        <header
            class="flex flex-wrap items-center justify-between gap-4 border-b px-5 py-5 md:px-6"
        >
            <Link
                :href="allParishes()"
                class="inline-flex rounded-sm no-underline"
                aria-label="Дрэва — галоўная старонка"
                ><DrevaBrand
            /></Link>
            <div class="flex flex-wrap items-center gap-4">
                <nav
                    aria-label="Агульныя каталогі"
                    class="flex flex-wrap gap-4"
                >
                    <Link :href="allParishes()">Усе парафіі</Link>
                    <Link :href="surnameDirectory()">Усе прозвішчы</Link>
                </nav>
                <Link :href="logout()" as="button" class="text-sm underline"
                    >Выйсці</Link
                >
            </div>
        </header>
        <div class="grid grid-cols-1 md:min-h-[calc(100vh-95px)]">
            <main
                id="archive-content"
                class="mx-auto w-full max-w-6xl min-w-0 px-4 py-6 md:px-7"
            >
                <Link
                    v-if="parent"
                    :href="parent.href"
                    class="archive-button mb-5"
                    >← {{ parent.label }}</Link
                >
                <nav
                    aria-label="Крошкі навігацыі"
                    class="mb-6 flex flex-wrap gap-2 text-xs"
                >
                    <Link :href="allParishes()">Усе парафіі</Link
                    ><template
                        v-if="
                            page.component === 'archive/Surnames' ||
                            (page.component === 'archive/Surname' && !parish)
                        "
                        ><span aria-hidden="true">/</span
                        ><Link :href="surnameDirectory()"
                            >Усе прозвішчы</Link
                        ></template
                    ><template v-if="parish"
                        ><span aria-hidden="true">/</span
                        ><Link :href="parishPage(parish.id)">{{
                            parish.name_be
                        }}</Link
                        ><template
                            v-if="
                                page.component === 'archive/ParishSurnames' ||
                                page.component === 'archive/Surname'
                            "
                            ><span aria-hidden="true">/</span
                            ><Link :href="surnameList(parish.id)"
                                >Прозвішчы</Link
                            ></template
                        ><template v-if="isMetricContext"
                            ><span aria-hidden="true">/</span
                            ><Link :href="bookList(parish.id)"
                                >Метрычныя кнігі</Link
                            ></template
                        ><template v-if="isRevisionContext"
                            ><span aria-hidden="true">/</span
                            ><Link :href="settlementList(parish.id)"
                                >Населеныя пункты</Link
                            ></template
                        ></template
                    ><template v-if="settlement"
                        ><span aria-hidden="true">/</span
                        ><Link :href="settlementPage(settlement.id)">{{
                            settlement.name_be
                        }}</Link></template
                    ><template
                        v-if="
                            settlement &&
                            (page.component === 'archive/Materials' || material)
                        "
                        ><span aria-hidden="true">/</span
                        ><Link :href="materialList(settlement.id)"
                            >Рэвізскія казкі</Link
                        ></template
                    ><template v-if="material"
                        ><span aria-hidden="true">/</span
                        ><Link :href="materialPage(material.id)">{{
                            materialTitle
                        }}</Link></template
                    ><template v-if="book"
                        ><span aria-hidden="true">/</span
                        ><Link :href="bookPage(book.id)">{{
                            book.year
                        }}</Link></template
                    ><template v-if="record"
                        ><span aria-hidden="true">/</span
                        ><span class="text-primary" aria-current="page">{{
                            record.revision_material_id ? 'Двор' : 'Акт'
                        }}</span></template
                    >
                </nav>
                <nav
                    v-if="parish"
                    aria-label="Раздзелы парафіі"
                    class="archive-tabs mb-6"
                >
                    <Link
                        :href="parishPage(parish.id)"
                        class="archive-tab"
                        :aria-current="
                            page.component === 'archive/Parish'
                                ? 'page'
                                : undefined
                        "
                        >Агляд парафіі</Link
                    >
                    <Link
                        :href="bookList(parish.id)"
                        class="archive-tab"
                        :aria-current="isMetricContext ? 'page' : undefined"
                        >Метрычныя кнігі</Link
                    >
                    <Link
                        :href="settlementList(parish.id)"
                        class="archive-tab"
                        :aria-current="isRevisionContext ? 'page' : undefined"
                        >Населеныя пункты</Link
                    >
                    <Link
                        :href="surnameList(parish.id)"
                        class="archive-tab"
                        :aria-current="
                            page.component === 'archive/ParishSurnames' ||
                            page.component === 'archive/Surname'
                                ? 'page'
                                : undefined
                        "
                        >Прозвішчы</Link
                    >
                </nav>
                <slot />
            </main>
        </div>
    </div>
</template>
<style>
html:has(.archive-shell) {
    scrollbar-gutter: stable;
}
@layer components {
    .archive-shell {
        --background: #fcf9f3;
        --foreground: #342b29;
        --primary: #792c3d;
        --primary-foreground: #fffaf6;
        --muted: #eae2d6;
        --muted-foreground: #71635c;
        --border: #d8ccbe;
        --input: #d8ccbe;
        --ring: #792c3d;
        --secondary: #eae2d6;
        --secondary-foreground: #342b29;
        --accent: #ead9d8;
        --accent-foreground: #792c3d;
        --destructive: #9d263c;
        color-scheme: light;
        background: #f3ede3;
        color: #342b29;
        overflow-wrap: anywhere;
        font:
            14px/1.5 system-ui,
            sans-serif;
    }
    .archive-shell * {
        border-color: var(--border);
    }
    .archive-shell a {
        color: #792c3d;
    }
    .archive-shell a:hover {
        text-decoration: underline;
    }
    .archive-shell :focus-visible {
        outline: 2px solid #792c3d;
        outline-offset: 3px;
    }
    .archive-shell h1 {
        font-family: Georgia, serif;
        font-size: 2rem;
        line-height: 1.2;
    }
    .archive-shell h2 {
        font-family: Georgia, serif;
    }
    .archive-shell input,
    .archive-shell select,
    .archive-shell textarea {
        min-width: 0;
        max-width: 100%;
    }
    .archive-shell select {
        width: 100%;
    }
    .archive-button {
        display: inline-flex;
        align-items: center;
        justify-content: center;
        gap: 8px;
        border: 1px solid #d8ccbe;
        border-radius: 6px;
        background: #fcf9f3;
        padding: 9px 13px;
        font-size: 13px;
        min-height: 38px;
        cursor: pointer;
    }
    .archive-seal {
        display: grid;
        place-items: center;
        width: 36px;
        height: 40px;
        border: 1px solid #792c3d;
        border-radius: 5px 5px 15px 15px;
        color: #792c3d;
        font:
            24px Georgia,
            serif;
    }
    .archive-paper {
        background: #fcf9f3;
        border: 1px solid #d8ccbe;
        border-radius: 8px;
    }
    .archive-page {
        width: 100%;
        min-width: 0;
    }
    .archive-shell .archive-eyebrow {
        font-family: system-ui, sans-serif;
        font-size: 11px;
        font-weight: 600;
        letter-spacing: 0.12em;
        text-transform: uppercase;
        color: #71635c;
    }
    .archive-shell a.archive-button:hover {
        background: #fcf9f3;
        text-decoration: none;
    }
    .archive-tabs {
        display: flex;
        flex-wrap: wrap;
        gap: 4px;
        border-bottom: 1px solid #d8ccbe;
        padding-bottom: 12px;
    }
    .archive-tab {
        border-radius: 5px;
        padding: 7px 10px;
        font-size: 12px;
        cursor: pointer;
    }
    .archive-tabs .archive-tab[aria-current='page'],
    .archive-tabs .archive-tab[aria-pressed='true'] {
        background: #792c3d;
        color: #fffaf6;
    }
    .archive-shell .archive-tab:hover {
        text-decoration: none;
    }
    .archive-shell .archive-record-row {
        display: block;
        padding: 17px 5px;
        color: #342b29;
    }
    .archive-shell .archive-record-row:hover {
        background: #fcf9f3;
        text-decoration: none;
    }
    [role='dialog'].archive-shell {
        background: #fcf9f3;
    }
}
.archive-shell [data-slot='button'],
.archive-shell [data-slot='dialog-trigger'] {
    width: fit-content;
    justify-self: start;
    min-width: 0;
    max-width: 100%;
    height: auto;
    min-height: 36px;
    white-space: normal;
}
.archive-shell [data-slot='button'][data-size='icon'] {
    width: 36px;
    height: 36px;
    min-width: 36px;
}
.archive-shell form input:not([type='checkbox']):not([type='radio']),
.archive-shell form select,
.archive-shell form textarea {
    background-color: #fcf9f3;
    color: #342b29;
}
:is(.archive-dialog-scroll, .archive-dialog-scroll textarea) {
    scrollbar-width: thin;
    scrollbar-color: #b79698 transparent;
}
@supports selector(::-webkit-scrollbar) {
    :is(.archive-dialog-scroll, .archive-dialog-scroll textarea) {
        scrollbar-width: auto;
        scrollbar-color: auto;
    }
    :is(
        .archive-dialog-scroll,
        .archive-dialog-scroll textarea
    )::-webkit-scrollbar {
        width: 8px;
        height: 8px;
    }
    :is(
        .archive-dialog-scroll,
        .archive-dialog-scroll textarea
    )::-webkit-scrollbar-track {
        background: transparent;
    }
    :is(
        .archive-dialog-scroll,
        .archive-dialog-scroll textarea
    )::-webkit-scrollbar-thumb {
        border: 2px solid #fcf9f3;
        border-radius: 999px;
        background: #b79698;
    }
    :is(
            .archive-dialog-scroll,
            .archive-dialog-scroll textarea
        )::-webkit-scrollbar-thumb:hover {
        background: #792c3d;
    }
    :is(
        .archive-dialog-scroll,
        .archive-dialog-scroll textarea
    )::-webkit-scrollbar-button {
        display: none;
        width: 0;
        height: 0;
    }
    :is(
        .archive-dialog-scroll,
        .archive-dialog-scroll textarea
    )::-webkit-scrollbar-corner {
        background: transparent;
    }
}
.archive-shell [data-variant='destructive'] {
    background-color: var(--destructive);
    color: #fffaf6;
}
.archive-shell [data-variant='destructive']:hover {
    background-color: #792c3d;
}
body:has([role='dialog'].archive-shell[data-state='open'])
    [data-slot='dialog-overlay'] {
    background-color: #342b295c;
}
</style>
