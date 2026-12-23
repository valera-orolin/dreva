<script setup lang="ts">
import SearchActions from '@/components/archive/SearchActions.vue';
import { Head, Link, useForm } from '@inertiajs/vue3';
import { ref } from 'vue';
import EditPanel from '@/components/archive/EditPanel.vue';
import SettlementForm from '@/components/archive/SettlementForm.vue';
import Heading from '@/components/archive/ArchiveHeading.vue';
import { Input } from '@/components/ui/input';
import { exportMethod, index, show } from '@/routes/archive/settlements';
import type { Paginated, Parish, Settlement } from '@/types/archive';
import { settlementTypeLabel } from '@/types/archive';

const props = defineProps<{
    parish: Parish;
    settlements: Paginated<Settlement>;
    search: string;
}>();
const searchForm = useForm({ q: props.search });
const searchUncertain = ref(false);
function submitSearch() {
    searchForm.get(index.url(props.parish.id), {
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
</script>
<template>
    <div class="archive-page grid gap-6">
        <Head :title="`Населеныя пункты — ${parish.name_be}`" /><Heading
            title="Населеныя пункты"
            :description="parish.name_be"
        >
            <EditPanel title="Дадаць населены пункт" v-slot="{ setProcessing }"
                ><SettlementForm
                    :parishes="[parish]"
                    :parish-id="parish.id"
                    @processing="setProcessing"
            /></EditPanel>
            <a :href="exportMethod.url(parish.id)" class="archive-button"
                >Спампаваць TXT</a
            >
        </Heading>

        <form class="grid gap-2" @submit.prevent="submitSearch">
            <label class="text-sm leading-6 font-normal" for="settlement-search"
                >Пошук па назвах, тыпе і заўвагах</label
            >
            <div class="flex flex-wrap items-center gap-2">
                <Input
                    class="w-full text-sm leading-6 font-normal sm:w-auto sm:flex-1"
                    id="settlement-search"
                    v-model="searchForm.q"
                    type="search"
                    placeholder="Назва або ўдакладненне"
                    maxlength="200"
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
            Знойдзена населеных пунктаў: {{ settlements.total }}
        </p>
        <p v-if="!settlements.data.length" class="archive-paper p-6">
            {{
                search
                    ? 'Нічога не знойдзена. Змяніце запыт.'
                    : 'Населеных пунктаў пакуль няма. Дадайце першы.'
            }}
        </p>
        <ul v-else class="archive-paper divide-y">
            <li v-for="settlement in settlements.data" :key="settlement.id">
                <Link
                    :href="show(settlement.id)"
                    class="grid gap-2 p-5 hover:bg-[#ead9d8]"
                    ><span class="font-serif text-xl">{{
                        settlement.name_be
                    }}</span
                    ><span class="text-sm text-[#71635c]"
                        >{{ settlementTypeLabel(settlement.settlement_type) }} ·
                        Рэвізскіх казак:
                        {{ settlement.materials_count ?? 0 }}</span
                    ><span
                        v-if="settlement.alternative_names?.length"
                        class="text-sm text-[#71635c]"
                        >{{
                            settlement.alternative_names
                                .map((item) => item.name)
                                .join(' · ')
                        }}</span
                    ><span
                        v-if="settlement.note"
                        class="text-sm whitespace-pre-wrap text-[#71635c]"
                        >{{ settlement.note }}</span
                    ></Link
                >
            </li>
        </ul>
        <nav
            aria-label="Старонкі населеных пунктаў"
            class="flex flex-wrap items-center justify-between gap-4"
        >
            <Link
                v-if="settlements.prev_page_url"
                :href="settlements.prev_page_url"
                class="archive-button"
                >Папярэдняя</Link
            ><span
                >{{ settlements.current_page }} /
                {{ settlements.last_page }}</span
            ><Link
                v-if="settlements.next_page_url"
                :href="settlements.next_page_url"
                class="archive-button"
                >Наступная</Link
            >
        </nav>
    </div>
</template>
