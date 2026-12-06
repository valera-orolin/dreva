<script setup lang="ts">
import { Head, Link, router, useForm } from '@inertiajs/vue3';
import { ref, watch } from 'vue';
import EditPanel from '@/components/archive/EditPanel.vue';
import BookForm from '@/components/archive/BookForm.vue';
import Heading from '@/components/archive/ArchiveHeading.vue';
import MetricActCard from '@/components/archive/MetricActCard.vue';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { show } from '@/routes/archive/books';
import { books as listBooks } from '@/routes/archive/parishes';
import type { ArchiveRecord, Book, Paginated, Parish } from '@/types/archive';
const props = defineProps<{
    parish: Parish;
    books: Paginated<Book>;
    parishes?: Parish[];
    search: string;
    actSearch: string;
    acts: Paginated<ArchiveRecord & { book: Book }> | null;
}>();
const searchForm = useForm({ q: props.search });
const actSearchForm = useForm({ act_q: props.actSearch });
const actSearchUncertain = ref(false);
watch(
    () => props.search,
    (value) => {
        searchForm.q = value;
    },
);
watch(
    () => props.actSearch,
    (value) => {
        actSearchForm.act_q = value;
    },
);
function submitActSearch() {
    actSearchForm
        .transform((data) => ({
            ...(data.act_q.trim() ? { act_q: data.act_q.trim() } : {}),
            ...(props.search ? { q: props.search } : {}),
            ...(props.books.current_page > 1
                ? { page: props.books.current_page }
                : {}),
        }))
        .get(listBooks.url(props.parish.id), {
            preserveState: true,
            preserveScroll: true,
            onNetworkError: () => {
                actSearchUncertain.value = true;
                return false;
            },
            onSuccess: () => {
                actSearchUncertain.value = false;
            },
        });
}
function resetActSearch() {
    actSearchForm.act_q = '';
    actSearchForm.clearErrors();
    submitActSearch();
}
const parishChoices = ref(props.parishes);
watch(
    () => props.parishes,
    (value) => {
        if (value) parishChoices.value = value;
    },
);
const choicesError = ref(false);
function loadChoices() {
    if (!parishChoices.value)
        router.reload({
            only: ['parishes'],
            onNetworkError: () => {
                choicesError.value = true;
                return false;
            },
            onSuccess: () => {
                choicesError.value = false;
            },
        });
}
const searchUncertain = ref(false);
function submitSearch() {
    searchForm
        .transform((data) => ({
            ...(data.q ? { q: data.q } : {}),
            ...(props.actSearch ? { act_q: props.actSearch } : {}),
            ...(props.acts && props.acts.current_page > 1
                ? { acts_page: props.acts.current_page }
                : {}),
        }))
        .get(listBooks.url(props.parish.id), {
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
</script>
<template>
    <div class="archive-page grid gap-6">
        <Head :title="`Метрычныя кнігі — ${parish.name_be}`" /><Heading
            title="Метрычныя кнігі"
            :description="parish.name_be"
        >
            <EditPanel
                title="Дадаць кнігу"
                reset-on-close
                :loading="!parishChoices"
                :load-error="choicesError"
                @open="loadChoices"
                v-slot="{ setProcessing }"
                ><BookForm
                    v-if="parishChoices"
                    :parishes="parishChoices"
                    :parish-id="parish.id"
                    @processing="setProcessing"
            /></EditPanel>
        </Heading>
        <form class="grid gap-2" @submit.prevent="submitSearch">
            <label class="text-sm leading-6 font-normal" for="year-search"
                >Пошук па годзе</label
            >
            <div class="flex flex-wrap gap-2">
                <Input
                    class="w-full text-sm leading-6 font-normal sm:w-auto sm:flex-1"
                    id="year-search"
                    v-model="searchForm.q"
                    type="search"
                    inputmode="numeric"
                    maxlength="4"
                    placeholder="Напрыклад, 1843"
                /><Button :disabled="searchForm.processing">Знайсці</Button
                ><Button
                    type="button"
                    variant="outline"
                    :disabled="searchForm.processing"
                    @click="resetSearch"
                    >Скінуць пошук</Button
                >
            </div>
            <p v-if="searchForm.errors.q" role="alert">
                {{ searchForm.errors.q }}
            </p>
        </form>
        <p v-if="searchForm.processing" role="status">Пошук…</p>
        <p v-if="searchUncertain" role="alert">
            Не ўдалося атрымаць вынікі пошуку. Папярэдні спіс застаўся ніжэй.
            Праверце злучэнне і націсніце «Знайсці» зноў.
        </p>
        <p class="text-sm text-muted-foreground">
            Знойдзена кніг: {{ books.total }}
        </p>
        <p v-if="!books.data.length" class="archive-paper p-6">
            {{
                search ? 'Кніг не знойдзена. Змяніце год.' : 'Кніг пакуль няма.'
            }}
        </p>
        <ul
            class="grid grid-cols-1 gap-3 min-[400px]:grid-cols-2 lg:grid-cols-3"
        >
            <li v-for="book in books.data" :key="book.id">
                <Link
                    :href="show(book.id)"
                    class="archive-paper grid gap-3 p-5 hover:bg-[#ead9d8]"
                    ><span class="font-serif text-3xl">{{ book.year }}</span
                    ><span class="text-sm text-[#71635c]"
                        >Метрычная кніга · актаў: {{ book.records_count }}</span
                    ></Link
                >
            </li>
        </ul>
        <nav
            aria-label="Старонкі кніг"
            class="flex flex-wrap items-center justify-between gap-4"
        >
            <Link
                v-if="books.prev_page_url"
                :href="books.prev_page_url"
                class="archive-button"
                >Папярэдняя</Link
            ><span>{{ books.current_page }} / {{ books.last_page }}</span
            ><Link
                v-if="books.next_page_url"
                :href="books.next_page_url"
                class="archive-button"
                >Наступная</Link
            >
        </nav>
        <section
            class="grid gap-4 border-t pt-6"
            aria-labelledby="parish-acts-title"
        >
            <h2 id="parish-acts-title" class="font-serif text-2xl">
                Акты за ўсе гады
            </h2>
            <form class="grid gap-2" @submit.prevent="submitActSearch">
                <label
                    class="text-sm leading-6 font-normal"
                    for="parish-act-search"
                    >Пошук па транскрыпцыі і перакладзе</label
                >
                <div class="flex flex-wrap gap-2">
                    <Input
                        id="parish-act-search"
                        v-model="actSearchForm.act_q"
                        type="search"
                        maxlength="255"
                        class="w-full text-sm leading-6 font-normal sm:w-auto sm:flex-1"
                    />
                    <Button :disabled="actSearchForm.processing"
                        >Знайсці</Button
                    >
                    <Button
                        type="button"
                        variant="outline"
                        :disabled="actSearchForm.processing"
                        @click="resetActSearch"
                        >Скінуць пошук</Button
                    >
                </div>
                <p v-if="actSearchForm.errors.act_q" role="alert">
                    {{ actSearchForm.errors.act_q }}
                </p>
            </form>
            <p v-if="actSearchForm.processing" role="status" class="text-sm">
                Пошук…
            </p>
            <p v-if="actSearchUncertain" role="alert" class="text-sm">
                Не ўдалося атрымаць вынікі пошуку. Паспрабуйце зноў.
            </p>
            <template v-if="acts">
                <p class="text-sm text-muted-foreground" role="status">
                    Знойдзена актаў: {{ acts.total }}
                </p>
                <p v-if="!acts.data.length" class="archive-paper p-5 text-sm">
                    Актаў не знойдзена.
                </p>
                <ul v-else class="archive-paper divide-y overflow-hidden">
                    <li v-for="record in acts.data" :key="record.id">
                        <MetricActCard
                            :record="record"
                            :book-id="record.book.id"
                            :book-year="record.book.year"
                        />
                    </li>
                </ul>
                <nav
                    v-if="acts.last_page > 1"
                    aria-label="Старонкі пошуку актаў"
                    class="flex flex-wrap items-center justify-between gap-3 text-sm"
                >
                    <Link
                        v-if="acts.prev_page_url"
                        :href="acts.prev_page_url"
                        preserve-scroll
                        class="archive-button"
                        >Папярэдняя</Link
                    >
                    <span
                        v-else
                        class="archive-button opacity-45"
                        aria-disabled="true"
                        >Папярэдняя</span
                    >
                    <span>{{ acts.current_page }} / {{ acts.last_page }}</span>
                    <Link
                        v-if="acts.next_page_url"
                        :href="acts.next_page_url"
                        preserve-scroll
                        class="archive-button"
                        >Наступная</Link
                    >
                    <span
                        v-else
                        class="archive-button opacity-45"
                        aria-disabled="true"
                        >Наступная</span
                    >
                </nav>
            </template>
        </section>
    </div>
</template>
