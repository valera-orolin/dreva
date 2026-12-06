import { index as surnameIndex } from '@/routes/archive/surnames';
import { index as parishSurnameIndex } from '@/routes/archive/parish-surnames';
import { usePage } from '@inertiajs/vue3';
import { computed, reactive } from 'vue';
import { show as showBook } from '@/routes/archive/books';
import {
    index as materialIndex,
    show as materialShow,
} from '@/routes/archive/materials';
import { books, index, show } from '@/routes/archive/parishes';
import {
    index as settlementIndex,
    show as settlementShow,
} from '@/routes/archive/settlements';
import type {
    Book,
    Parish,
    RevisionMaterial,
    Settlement,
} from '@/types/archive';

const lists = reactive<Record<string, Record<string, string>>>({});

type ArchiveContext = {
    parishId?: number;
    bookId?: number;
    settlementId?: number;
    materialId?: number;
};

export function rememberArchiveList(
    component: string,
    url: string,
    context: ArchiveContext = {},
) {
    const key =
        component === 'archive/Surnames'
            ? 'surnames'
            : component === 'archive/ParishSurnames' && context.parishId
              ? `parish-${context.parishId}-surnames`
              : component === 'archive/Parishes'
                ? 'directory'
                : component === 'archive/Books' && context.parishId
                  ? `parish-${context.parishId}-books`
                  : component === 'archive/Book' && context.bookId
                    ? `book-${context.bookId}`
                    : component === 'archive/Settlements' && context.parishId
                      ? `parish-${context.parishId}-settlements`
                      : component === 'archive/Settlement' &&
                          context.settlementId
                        ? `settlement-${context.settlementId}`
                        : component === 'archive/Materials' &&
                            context.settlementId
                          ? `settlement-${context.settlementId}-materials`
                          : component === 'archive/Material' &&
                              context.materialId
                            ? `material-${context.materialId}`
                            : null;
    if (key)
        lists[key] = Object.fromEntries(
            new URL(url, 'http://archive.local').searchParams,
        );
}

export function useArchiveNavigation() {
    const page = usePage();
    const material = computed(
        () => page.props.material as RevisionMaterial | undefined,
    );
    const settlement = computed(
        () =>
            (page.props.settlement as Settlement | undefined) ??
            material.value?.settlement,
    );
    const parish = computed(
        () =>
            (page.props.parish as Parish | undefined) ??
            (page.props.book as Book | undefined)?.parish ??
            settlement.value?.parish ??
            material.value?.settlement?.parish,
    );
    const directory = computed(() => index({ query: lists.directory ?? {} }));
    const bookList = (id: number) =>
        books(id, { query: lists[`parish-${id}-books`] ?? {} });
    const bookPage = (id: number) =>
        showBook(id, { query: lists[`book-${id}`] ?? {} });
    const settlementList = (id: number) =>
        settlementIndex(id, {
            query: lists[`parish-${id}-settlements`] ?? {},
        });
    const settlementPage = (id: number) =>
        settlementShow(id, { query: lists[`settlement-${id}`] ?? {} });
    const materialList = (settlementId: number) =>
        materialIndex(settlementId, {
            query: lists[`settlement-${settlementId}-materials`] ?? {},
        });
    const materialPage = (id: number) =>
        materialShow(id, { query: lists[`material-${id}`] ?? {} });

    return {
        surnameDirectory: () => surnameIndex({ query: lists.surnames ?? {} }),
        surnameList: (id: number) =>
            parishSurnameIndex(id, {
                query: lists[`parish-${id}-surnames`] ?? {},
            }),
        material,
        parish,
        settlement,
        directory,
        bookList,
        bookPage,
        settlementList,
        settlementPage,
        materialList,
        materialPage,
        parishPage: show,
    };
}
