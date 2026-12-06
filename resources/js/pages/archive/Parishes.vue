<script setup lang="ts">
import { Head, Link, useForm } from '@inertiajs/vue3';
import { ref } from 'vue';
import EditPanel from '@/components/archive/EditPanel.vue';
import ParishForm from '@/components/archive/ParishForm.vue';
import ParishConfessions from '@/components/archive/ParishConfessions.vue';
import Heading from '@/components/archive/ArchiveHeading.vue';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { index, show } from '@/routes/archive/parishes';
import type { Paginated, Parish } from '@/types/archive';
const props = defineProps<{ parishes: Paginated<Parish>; search: string }>();
const searchForm = useForm({ q: props.search });
const searchUncertain = ref(false);
function submitSearch() {
    searchForm
        .transform((data) => (data.q ? data : {}))
        .get(index.url(), {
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
        <Head title="Усе парафіі" /><Heading title="Усе парафіі"
            ><EditPanel title="Дадаць парафію" v-slot="{ setProcessing }"
                ><ParishForm @processing="setProcessing" /></EditPanel
        ></Heading>
        <form class="grid gap-2" @submit.prevent="submitSearch">
            <label class="text-sm leading-6 font-normal" for="parish-search"
                >Пошук па назвах, канфесіі і заўвагах</label
            >
            <div class="flex flex-wrap gap-2">
                <Input
                    class="w-full text-sm leading-6 font-normal sm:w-auto sm:flex-1"
                    id="parish-search"
                    v-model="searchForm.q"
                    type="search"
                    placeholder="Назва або ўдакладненне"
                    maxlength="200"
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
            Знойдзена парафій: {{ parishes.total }}
        </p>
        <p v-if="!parishes.data.length" class="archive-paper p-6">
            {{
                search
                    ? 'Нічога не знойдзена. Змяніце запыт.'
                    : 'Парафій пакуль няма. Дадайце першую.'
            }}
        </p>
        <ul v-else class="archive-paper divide-y overflow-hidden">
            <li v-for="parish in parishes.data" :key="parish.id">
                <Link
                    :href="show(parish.id)"
                    class="group grid gap-5 p-5 text-foreground hover:bg-[#f3ede3] hover:no-underline sm:p-6"
                    ><h2
                        class="font-serif text-xl text-primary group-hover:underline"
                    >
                        {{ parish.name_be }}
                    </h2>
                    <div class="grid gap-5 md:grid-cols-[minmax(0,1fr)_18rem]">
                        <div class="grid content-start gap-2">
                            <p
                                class="text-sm font-medium text-muted-foreground"
                            >
                                Канфесіі
                            </p>
                            <ParishConfessions :parish="parish" />
                        </div>
                        <dl
                            class="grid content-start gap-2 border-t pt-4 text-sm leading-6 md:border-t-0 md:border-l md:pt-0 md:pl-5"
                        >
                            <div
                                class="flex items-baseline justify-between gap-4"
                            >
                                <dt class="text-muted-foreground">
                                    Метрычныя кнігі
                                </dt>
                                <dd class="font-semibold text-primary">
                                    {{ parish.books_count ?? 0 }}
                                </dd>
                            </div>
                            <div
                                class="flex items-baseline justify-between gap-4"
                            >
                                <dt class="text-muted-foreground">
                                    Населеныя пункты
                                </dt>
                                <dd class="font-semibold text-primary">
                                    {{ parish.settlements_count ?? 0 }}
                                </dd>
                            </div>
                        </dl>
                    </div>
                    <div
                        v-if="parish.note"
                        class="grid gap-1 text-sm leading-6"
                    >
                        <p class="font-medium text-muted-foreground">Заўвага</p>
                        <p
                            class="max-w-prose whitespace-pre-wrap text-foreground"
                        >
                            {{ parish.note }}
                        </p>
                    </div>
                </Link>
            </li>
        </ul>
        <nav
            aria-label="Старонкі парафій"
            class="flex flex-wrap items-center justify-between gap-4"
        >
            <Link
                v-if="parishes.prev_page_url"
                :href="parishes.prev_page_url"
                class="archive-button"
                >Папярэдняя</Link
            ><span>{{ parishes.current_page }} / {{ parishes.last_page }}</span
            ><Link
                v-if="parishes.next_page_url"
                :href="parishes.next_page_url"
                class="archive-button"
                >Наступная</Link
            >
        </nav>
    </div>
</template>
