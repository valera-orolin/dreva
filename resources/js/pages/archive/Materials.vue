<script setup lang="ts">
import SearchActions from '@/components/archive/SearchActions.vue';
import { Head, Link, useForm } from '@inertiajs/vue3';
import { ref, watch } from 'vue';
import EditPanel from '@/components/archive/EditPanel.vue';
import HouseholdCard from '@/components/archive/HouseholdCard.vue';
import RevisionMaterialForm from '@/components/archive/RevisionMaterialForm.vue';
import Heading from '@/components/archive/ArchiveHeading.vue';
import { Input } from '@/components/ui/input';
import { index, show } from '@/routes/archive/materials';
import type {
    ArchiveRecord,
    Paginated,
    Parish,
    RevisionMaterial,
    Settlement,
} from '@/types/archive';

const props = defineProps<{
    parish: Parish;
    settlement: Settlement;
    materials: Paginated<RevisionMaterial>;
    search: string;
    householdSearch: string;
    households: Paginated<
        ArchiveRecord & { material: RevisionMaterial }
    > | null;
}>();
const searchForm = useForm({ q: props.search });
const householdSearchForm = useForm({ household_q: props.householdSearch });
const householdSearchUncertain = ref(false);
watch(
    () => props.search,
    (value) => {
        searchForm.q = value;
    },
);
watch(
    () => props.householdSearch,
    (value) => {
        householdSearchForm.household_q = value;
    },
);
function submitHouseholdSearch() {
    householdSearchForm
        .transform((data) => ({
            ...(data.household_q.trim()
                ? { household_q: data.household_q.trim() }
                : {}),
            ...(props.search ? { q: props.search } : {}),
            ...(props.materials.current_page > 1
                ? { page: props.materials.current_page }
                : {}),
        }))
        .get(index.url(props.settlement.id), {
            preserveState: true,
            preserveScroll: true,
            onNetworkError: () => {
                householdSearchUncertain.value = true;
                return false;
            },
            onSuccess: () => {
                householdSearchUncertain.value = false;
            },
        });
}
function resetHouseholdSearch() {
    householdSearchForm.household_q = '';
    householdSearchForm.clearErrors();
    submitHouseholdSearch();
}
const searchUncertain = ref(false);
function submitSearch() {
    searchForm
        .transform((data) => ({
            ...(data.q ? { q: data.q } : {}),
            ...(props.householdSearch
                ? { household_q: props.householdSearch }
                : {}),
            ...(props.households && props.households.current_page > 1
                ? { households_page: props.households.current_page }
                : {}),
        }))
        .get(index.url(props.settlement.id), {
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
function materialYear(material: RevisionMaterial) {
    return material.year === null ? 'Год невядомы' : `${material.year} год`;
}
</script>
<template>
    <div class="archive-page grid gap-6">
        <Head :title="`Рэвізскія казкі — ${settlement.name_be}`" /><Heading
            title="Рэвізскія казкі"
            :description="`${settlement.name_be} · ${parish.name_be}`"
        >
            <EditPanel title="Дадаць рэвізскую казку" v-slot="{ setProcessing }"
                ><RevisionMaterialForm
                    :settlement="settlement"
                    @processing="setProcessing"
            /></EditPanel>
        </Heading>

        <form class="grid gap-2" @submit.prevent="submitSearch">
            <label class="text-sm leading-6 font-normal" for="material-search"
                >Пошук па годзе</label
            >
            <div class="flex flex-wrap items-center gap-2">
                <Input
                    class="w-full text-sm leading-6 font-normal sm:w-auto sm:flex-1"
                    id="material-search"
                    v-model="searchForm.q"
                    type="search"
                    placeholder="Напрыклад, 1816"
                    maxlength="4"
                    inputmode="numeric"
                /><SearchActions
                    :processing="searchForm.processing"
                    @reset="
                        searchForm.q = '';
                        searchForm.clearErrors();
                        submitSearch();
                    "
                />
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
            Знойдзена казак: {{ materials.total }}
        </p>
        <p v-if="!materials.data.length" class="archive-paper p-6">
            {{
                search
                    ? 'Нічога не знойдзена. Змяніце запыт.'
                    : 'Рэвізскіх казак пакуль няма. Дадайце першы.'
            }}
        </p>
        <ul
            v-else
            class="grid grid-cols-1 gap-3 min-[400px]:grid-cols-2 lg:grid-cols-3"
        >
            <li v-for="material in materials.data" :key="material.id">
                <Link
                    :href="show(material.id)"
                    class="archive-paper grid gap-3 p-5 hover:bg-[#ead9d8]"
                    ><span class="font-serif text-2xl">{{
                        materialYear(material)
                    }}</span
                    ><span class="text-sm text-[#71635c]"
                        >Двароў: {{ material.records_count ?? 0 }}</span
                    ></Link
                >
            </li>
        </ul>
        <nav
            aria-label="Старонкі рэвізскіх казак"
            class="flex flex-wrap items-center justify-between gap-4"
        >
            <Link
                v-if="materials.prev_page_url"
                :href="materials.prev_page_url"
                class="archive-button"
                >Папярэдняя</Link
            ><span
                >{{ materials.current_page }} / {{ materials.last_page }}</span
            ><Link
                v-if="materials.next_page_url"
                :href="materials.next_page_url"
                class="archive-button"
                >Наступная</Link
            >
        </nav>
        <section
            class="grid gap-4 border-t pt-6"
            aria-labelledby="settlement-households-title"
        >
            <h2 id="settlement-households-title" class="font-serif text-2xl">
                Двары за ўсе гады
            </h2>
            <form class="grid gap-2" @submit.prevent="submitHouseholdSearch">
                <label
                    class="text-sm leading-6 font-normal"
                    for="settlement-household-search"
                    >Пошук па транскрыпцыі і перакладзе</label
                >
                <div class="flex flex-wrap items-center gap-2">
                    <Input
                        id="settlement-household-search"
                        v-model="householdSearchForm.household_q"
                        type="search"
                        maxlength="255"
                        class="w-full text-sm leading-6 font-normal sm:w-auto sm:flex-1"
                    />
                    <SearchActions
                        :processing="householdSearchForm.processing"
                        @reset="resetHouseholdSearch"
                    />
                </div>
                <p v-if="householdSearchForm.errors.household_q" role="alert">
                    {{ householdSearchForm.errors.household_q }}
                </p>
            </form>
            <p
                v-if="householdSearchForm.processing"
                role="status"
                class="text-sm"
            >
                Пошук…
            </p>
            <p v-if="householdSearchUncertain" role="alert" class="text-sm">
                Не ўдалося атрымаць вынікі пошуку. Паспрабуйце зноў.
            </p>
            <template v-if="households">
                <p class="text-sm text-muted-foreground" role="status">
                    Знойдзена двароў: {{ households.total }}
                </p>
                <p
                    v-if="!households.data.length"
                    class="archive-paper p-5 text-sm"
                >
                    Двароў не знойдзена.
                </p>
                <ul v-else class="archive-paper divide-y overflow-hidden">
                    <li v-for="record in households.data" :key="record.id">
                        <HouseholdCard
                            :record="record"
                            :material-id="record.material.id"
                            :material-year="record.material.year"
                        />
                    </li>
                </ul>
                <nav
                    v-if="households.last_page > 1"
                    aria-label="Старонкі пошуку двароў"
                    class="flex flex-wrap items-center justify-between gap-3 text-sm"
                >
                    <Link
                        v-if="households.prev_page_url"
                        :href="households.prev_page_url"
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
                    <span
                        >{{ households.current_page }} /
                        {{ households.last_page }}</span
                    >
                    <Link
                        v-if="households.next_page_url"
                        :href="households.next_page_url"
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
