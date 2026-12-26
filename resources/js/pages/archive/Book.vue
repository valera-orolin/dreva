<script setup lang="ts">
import SearchActions from '@/components/archive/SearchActions.vue';
import { Head, Link, router, useForm } from '@inertiajs/vue3';
import { computed, ref, watch } from 'vue';
import ConfirmDeletion from '@/components/archive/ConfirmDeletion.vue';
import EditPanel from '@/components/archive/EditPanel.vue';
import BookForm from '@/components/archive/BookForm.vue';
import ImportRecordsForm from '@/components/archive/ImportRecordsForm.vue';
import RecordForm from '@/components/archive/RecordForm.vue';
import Heading from '@/components/archive/ArchiveHeading.vue';
import MetricActCard from '@/components/archive/MetricActCard.vue';
import { Input } from '@/components/ui/input';
import { destroy, show } from '@/routes/archive/books';
import { metricRecordKinds } from '@/types/archive';
import type {
    ArchiveRecord,
    Book,
    Paginated,
    Parish,
    RecordKind,
} from '@/types/archive';
const props = defineProps<{
    book: Book;
    books?: Book[];
    records: Paginated<ArchiveRecord>;
    parishes?: Parish[];
    kind: RecordKind | null;
    search: string;
}>();
const searchForm = useForm({ q: props.search });
const deletion = useForm({});
const importedRecords = ref<number | null>(null);
const deletionUncertain = ref(false);
const deletionDisabledReason = computed(() =>
    (props.book.total_records_count ?? props.book.records_count ?? 0) > 0
        ? 'Выдаленне немагчыма: у кнізе ёсць запісы.'
        : undefined,
);
function deleteBook() {
    if (
        deletionDisabledReason.value ||
        deletion.processing ||
        deletionUncertain.value
    )
        return;
    deletion.submit(destroy(props.book.id), {
        onNetworkError: () => {
            deletionUncertain.value = true;
            return false;
        },
    });
}
const searchUncertain = ref(false);
watch(
    () => props.search,
    (value) => {
        searchForm.q = value;
    },
);
function submitSearch() {
    searchForm
        .transform((data) => ({
            ...(data.q.trim() ? { q: data.q.trim() } : {}),
            ...(props.kind ? { kind: props.kind } : {}),
        }))
        .get(show.url(props.book.id), {
            preserveState: true,
            onNetworkError: () => {
                searchUncertain.value = true;
                return false;
            },
            onSuccess: () => {
                searchUncertain.value = false;
            },
        });
}
function resetSearch() {
    searchForm.q = '';
    searchForm.clearErrors();
    submitSearch();
}
const bookChoices = ref(props.books);
const parishChoices = ref(props.parishes);
watch(
    () => [props.books, props.book] as const,
    ([books, currentBook]) => {
        const choices = books ?? bookChoices.value;
        if (choices) {
            bookChoices.value = choices.map((book) =>
                book.id === currentBook.id ? currentBook : book,
            );
        }
    },
);
watch(
    () => props.parishes,
    (value) => {
        if (value) parishChoices.value = value;
    },
);
const choicesError = ref(false);
function loadChoices(key: 'books' | 'parishes') {
    if (!(key === 'books' ? bookChoices.value : parishChoices.value))
        router.reload({
            only: [key],
            onNetworkError: () => {
                choicesError.value = true;
                return false;
            },
            onSuccess: () => {
                choicesError.value = false;
            },
        });
}
</script>
<template>
    <div class="archive-page grid gap-6">
        <Head :title="`Кніга ${book.year}`" />
        <Heading
            :title="`Метрычная кніга ${book.year}`"
            :description="book.parish?.name_be"
        >
            <EditPanel
                title="Дадаць акт"
                :loading="!bookChoices"
                :load-error="choicesError"
                @open="loadChoices('books')"
                v-slot="{ setProcessing, closeAfterSave }"
            >
                <RecordForm
                    v-if="bookChoices"
                    source="metric"
                    :parent-id="book.id"
                    :books="bookChoices"
                    @processing="setProcessing"
                    @saved="closeAfterSave"
                />
            </EditPanel>
            <EditPanel
                title="Імпартаваць JSON"
                variant="outline"
                v-slot="{ setProcessing, closeAfterSave }"
            >
                <ImportRecordsForm
                    :book-id="book.id"
                    @processing="setProcessing"
                    @cancel="closeAfterSave"
                    @saved="
                        (count) => {
                            importedRecords = count;
                            closeAfterSave();
                        }
                    "
                />
            </EditPanel>
            <EditPanel
                title="Рэдагаваць кнігу"
                variant="outline"
                :loading="!parishChoices"
                :load-error="choicesError"
                @open="loadChoices('parishes')"
                v-slot="{ setProcessing }"
            >
                <BookForm
                    v-if="parishChoices"
                    :book="book"
                    :parishes="parishChoices"
                    @processing="setProcessing"
                />
            </EditPanel>
            <ConfirmDeletion
                :title="`Выдаліць метрычную кнігу ${book.year}?`"
                description="Кніга будзе выдаленая. Аднаўленне не прадугледжанае."
                :processing="deletion.processing"
                :disabled-reason="deletionDisabledReason"
                :uncertain="deletionUncertain"
                :errors="deletion.errors"
                @confirm="deleteBook"
                >Выдаліць метрычную кнігу</ConfirmDeletion
            >
        </Heading>
        <p v-if="importedRecords !== null" role="status">
            Імпарт завершаны. Дададзена запісаў: {{ importedRecords }}.
        </p>
        <section class="min-w-0">
            <nav aria-label="Тып акта" class="archive-tabs">
                <Link
                    :href="
                        show(book.id, { query: search ? { q: search } : {} })
                    "
                    :aria-current="!kind ? 'page' : undefined"
                    class="archive-tab"
                    >Усе акты</Link
                >
                <Link
                    v-for="(label, value) in metricRecordKinds"
                    :key="value"
                    :href="
                        show(book.id, {
                            query: {
                                kind: value,
                                ...(search ? { q: search } : {}),
                            },
                        })
                    "
                    :aria-current="kind === value ? 'page' : undefined"
                    class="archive-tab"
                    >{{ label }}</Link
                >
            </nav>
            <form class="mt-4 grid gap-2" @submit.prevent="submitSearch">
                <label class="text-sm leading-6 font-normal" for="act-search"
                    >Пошук па транскрыпцыі і перакладзе</label
                >
                <div class="flex flex-wrap items-center gap-2">
                    <Input
                        id="act-search"
                        v-model="searchForm.q"
                        type="search"
                        class="w-full text-sm leading-6 font-normal sm:w-auto sm:flex-1"
                    />
                    <SearchActions
                        :processing="searchForm.processing"
                        @reset="resetSearch"
                    />
                </div>
                <p v-if="searchForm.errors.q" role="alert">
                    {{ searchForm.errors.q }}
                </p>
            </form>
            <p v-if="searchUncertain" role="alert" class="mt-2 text-sm">
                Не ўдалося атрымаць вынікі пошуку. Паспрабуйце зноў.
            </p>
            <p class="my-4 text-sm text-muted-foreground" role="status">
                Актаў: {{ records.total }}
            </p>
            <p
                v-if="!records.data.length"
                class="py-6 text-sm text-muted-foreground"
            >
                {{ search ? 'Актаў не знойдзена.' : 'Запісаў пакуль няма.' }}
            </p>
            <ul
                v-if="records.data.length"
                class="archive-paper divide-y overflow-hidden"
            >
                <li v-for="record in records.data" :key="record.id">
                    <MetricActCard :record="record" :book-id="book.id">
                        <template #actions>
                            <EditPanel
                                title="Рэдагаваць акт"
                                icon-only
                                variant="ghost"
                                :loading="!bookChoices"
                                :load-error="choicesError"
                                @open="loadChoices('books')"
                                v-slot="{ setProcessing, closeAfterSave }"
                            >
                                <RecordForm
                                    v-if="bookChoices"
                                    :record="record"
                                    source="metric"
                                    :parent-id="book.id"
                                    :books="bookChoices"
                                    @processing="setProcessing"
                                    @saved="closeAfterSave"
                                />
                            </EditPanel>
                        </template>
                    </MetricActCard>
                </li>
            </ul>
            <nav
                aria-label="Старонкі актаў"
                class="mt-5 flex flex-wrap items-center justify-between gap-3"
            >
                <Link
                    v-if="records.prev_page_url"
                    :href="records.prev_page_url"
                    class="archive-button"
                    >Папярэдняя</Link
                >
                <span
                    v-else
                    class="archive-button opacity-45"
                    aria-disabled="true"
                    >Папярэдняя</span
                >
                <span class="text-sm text-muted-foreground"
                    >Старонка {{ records.current_page }} /
                    {{ records.last_page }}</span
                >
                <Link
                    v-if="records.next_page_url"
                    :href="records.next_page_url"
                    class="archive-button"
                    >Далей →</Link
                >
                <span
                    v-else
                    class="archive-button opacity-45"
                    aria-disabled="true"
                    >Далей →</span
                >
            </nav>
        </section>
    </div>
</template>
