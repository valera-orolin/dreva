<script setup lang="ts">
import { Head, Link, router, useForm } from '@inertiajs/vue3';
import { computed, ref, watch } from 'vue';
import ConfirmDeletion from '@/components/archive/ConfirmDeletion.vue';
import EditPanel from '@/components/archive/EditPanel.vue';
import HouseholdCard from '@/components/archive/HouseholdCard.vue';
import RecordForm from '@/components/archive/RecordForm.vue';
import RevisionMaterialForm from '@/components/archive/RevisionMaterialForm.vue';
import Heading from '@/components/archive/ArchiveHeading.vue';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { destroy, show } from '@/routes/archive/materials';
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
    material: RevisionMaterial;
    households: Paginated<ArchiveRecord>;
    search: string;
    materials?: RevisionMaterial[];
}>();
const searchForm = useForm({ q: props.search });
const deletion = useForm({});
const deletionUncertain = ref(false);
const deletionDisabledReason = computed(() =>
    (props.material.records_count ?? 0) > 0
        ? 'Выдаленне немагчыма: у рэвізскай казцы ёсць двары.'
        : undefined,
);
function remove() {
    if (
        deletionDisabledReason.value ||
        deletion.processing ||
        deletionUncertain.value
    )
        return;
    deletion.submit(destroy(props.material.id), {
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
        .transform((data) => (data.q.trim() ? { q: data.q.trim() } : {}))
        .get(show.url(props.material.id), {
            preserveState: true,
            preserveScroll: true,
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
const materialChoices = ref(props.materials);
watch(
    () => [props.materials, props.material] as const,
    ([materials, currentMaterial]) => {
        const choices = materials ?? materialChoices.value;
        if (choices) {
            materialChoices.value = choices.map((material) =>
                material.id === currentMaterial.id ? currentMaterial : material,
            );
        }
    },
);
const choicesError = ref(false);
function loadChoices() {
    if (!materialChoices.value)
        router.reload({
            only: ['materials'],
            onNetworkError: () => {
                choicesError.value = true;
                return false;
            },
            onSuccess: () => {
                choicesError.value = false;
            },
        });
}
function materialYear(material: RevisionMaterial) {
    return material.year === null ? 'Год невядомы' : `${material.year} год`;
}
</script>
<template>
    <div class="archive-page grid gap-6">
        <Head :title="`Рэвізская казка ${materialYear(material)}`" /><Heading
            :title="`Рэвізская казка ${materialYear(material)}`"
            :description="`${settlement.name_be} · ${parish.name_be}`"
        >
            <EditPanel
                title="Дадаць двор"
                :loading="!materialChoices"
                :load-error="choicesError"
                @open="loadChoices"
                v-slot="{ setProcessing, closeAfterSave }"
                ><RecordForm
                    v-if="materialChoices"
                    :material="material"
                    :materials="materialChoices"
                    @processing="setProcessing"
                    @saved="closeAfterSave"
            /></EditPanel>
            <EditPanel
                title="Рэдагаваць рэвізскую казку"
                variant="outline"
                v-slot="{ setProcessing }"
                ><RevisionMaterialForm
                    :material="material"
                    :settlement="settlement"
                    @processing="setProcessing"
            /></EditPanel>
            <ConfirmDeletion
                :title="`Выдаліць рэвізскую казку ${materialYear(material)}?`"
                description="Казка будзе выдаленая цалкам. Аднаўленне немагчымае."
                :processing="deletion.processing"
                :disabled-reason="deletionDisabledReason"
                :uncertain="deletionUncertain"
                :errors="deletion.errors"
                @confirm="remove"
                >Выдаліць рэвізскую казку</ConfirmDeletion
            >
        </Heading>

        <section class="grid gap-4">
            <h2 class="text-xl font-semibold">Двары</h2>
            <form class="grid gap-2" @submit.prevent="submitSearch">
                <label
                    for="household-search"
                    class="text-sm leading-6 font-normal"
                    >Пошук па транскрыпцыі і перакладзе</label
                >
                <div class="flex flex-wrap gap-2">
                    <Input
                        id="household-search"
                        v-model="searchForm.q"
                        type="search"
                        maxlength="255"
                        class="w-full text-sm leading-6 font-normal sm:w-auto sm:flex-1"
                    />
                    <Button :disabled="searchForm.processing">Знайсці</Button>
                    <Button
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
            <p v-if="searchForm.processing" role="status" class="text-sm">
                Пошук…
            </p>
            <p v-if="searchUncertain" role="alert" class="text-sm">
                Не ўдалося атрымаць вынікі пошуку. Паспрабуйце зноў.
            </p>
            <p class="text-sm text-muted-foreground" role="status">
                {{ search ? 'Знойдзена двароў' : 'Двароў' }}:
                {{ households.total }}
            </p>
            <p v-if="!households.data.length">
                {{ search ? 'Двароў не знойдзена.' : 'Двароў пакуль няма.' }}
            </p>
            <ul v-else class="archive-paper divide-y overflow-hidden">
                <li v-for="record in households.data" :key="record.id">
                    <HouseholdCard :record="record" :material-id="material.id">
                        <template #actions>
                            <EditPanel
                                title="Рэдагаваць двор"
                                icon-only
                                variant="ghost"
                                :loading="!materialChoices"
                                :load-error="choicesError"
                                @open="loadChoices"
                                v-slot="{ setProcessing, closeAfterSave }"
                            >
                                <RecordForm
                                    v-if="materialChoices"
                                    :record="record"
                                    :material="material"
                                    :materials="materialChoices"
                                    @processing="setProcessing"
                                    @saved="closeAfterSave"
                                />
                            </EditPanel>
                        </template>
                    </HouseholdCard>
                </li>
            </ul>
            <nav
                aria-label="Старонкі двароў"
                class="flex flex-wrap items-center justify-between gap-3 text-sm"
            >
                <Link
                    v-if="households.prev_page_url"
                    :href="households.prev_page_url"
                    >Папярэдняя</Link
                ><span
                    >{{ households.current_page }} /
                    {{ households.last_page }}</span
                ><Link
                    v-if="households.next_page_url"
                    :href="households.next_page_url"
                    >Наступная</Link
                >
            </nav>
        </section>
    </div>
</template>
