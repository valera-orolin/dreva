<script setup lang="ts">
import { Head, Link, useForm } from '@inertiajs/vue3';
import { computed, ref } from 'vue';
import EditPanel from '@/components/archive/EditPanel.vue';
import ParishForm from '@/components/archive/ParishForm.vue';
import ParishConfessions from '@/components/archive/ParishConfessions.vue';
import BookForm from '@/components/archive/BookForm.vue';
import SettlementForm from '@/components/archive/SettlementForm.vue';
import Heading from '@/components/archive/ArchiveHeading.vue';
import { useArchiveNavigation } from '@/composables/useArchiveNavigation';
import { index as surnameIndex } from '@/routes/archive/parish-surnames';
import { destroy } from '@/routes/archive/parishes';
import ConfirmDeletion from '@/components/archive/ConfirmDeletion.vue';
import type { Parish } from '@/types/archive';
const props = defineProps<{
    parish: Parish;
}>();
const { bookList, settlementList } = useArchiveNavigation();
const deletionDisabledReason = computed(() => {
    const books = (props.parish.books_count ?? 0) > 0;
    const settlements = (props.parish.settlements_count ?? 0) > 0;
    if (!books && !settlements) return undefined;
    return `Выдаленне немагчыма: у парафіі ёсць ${books && settlements ? 'метрычныя кнігі і населеныя пункты' : books ? 'метрычныя кнігі' : 'населеныя пункты'}.`;
});
const deletion = useForm({});
const deletionOutcomeUncertain = ref(false);
function deleteParish() {
    if (deletionDisabledReason.value) return;
    deletion.submit(destroy(props.parish.id), {
        onNetworkError: () => {
            deletionOutcomeUncertain.value = true;
            return false;
        },
    });
}
</script>
<template>
    <div class="archive-page grid gap-6">
        <Head :title="parish.name_be" />
        <Heading :title="parish.name_be" eyebrow="Парафія">
            <template #subtitle>
                <p
                    v-if="parish.note"
                    class="max-w-prose pt-2 text-sm leading-6 whitespace-pre-wrap"
                >
                    {{ parish.note }}
                </p>
            </template>
            <EditPanel
                title="Рэдагаваць парафію"
                variant="outline"
                v-slot="{ setProcessing }"
            >
                <ParishForm :parish="parish" @processing="setProcessing" />
            </EditPanel>
            <ConfirmDeletion
                :title="`Выдаліць парафію «${parish.name_be}»?`"
                description="Можна выдаліць толькі парафію без кніг і населеных пунктаў."
                :processing="deletion.processing"
                :disabled-reason="deletionDisabledReason"
                :uncertain="deletionOutcomeUncertain"
                :errors="deletion.errors"
                @confirm="deleteParish"
                >Выдаліць парафію</ConfirmDeletion
            >
        </Heading>
        <div
            class="archive-paper grid"
            :class="
                parish.alternative_names?.length
                    ? 'divide-y md:grid-cols-2 md:divide-x md:divide-y-0'
                    : ''
            "
        >
            <section class="grid content-start gap-3 p-5">
                <p class="text-sm font-medium text-muted-foreground">
                    Канфесіі
                </p>
                <ParishConfessions :parish="parish" />
            </section>
            <section
                v-if="parish.alternative_names?.length"
                class="grid content-start gap-3 p-5"
            >
                <p class="text-sm font-medium text-muted-foreground">
                    Альтэрнатыўныя назвы
                </p>
                <ul class="flex flex-wrap gap-2 text-sm leading-6">
                    <li
                        v-for="(alternative, index) in parish.alternative_names"
                        :key="index"
                        class="rounded-md border bg-[#f3ede3] px-3 py-1"
                    >
                        {{ alternative.name
                        }}<span
                            v-if="alternative.language"
                            class="text-muted-foreground"
                        >
                            ({{ alternative.language }})</span
                        >
                    </li>
                </ul>
            </section>
        </div>
        <div
            class="archive-paper grid divide-y sm:grid-cols-2 sm:divide-x sm:divide-y-0"
        >
            <section class="grid content-start gap-4 p-5">
                <h2 class="text-[22px]">Метрычныя кнігі</h2>
                <p class="font-serif text-3xl text-primary">
                    {{ parish.books_count ?? 0 }}
                </p>
                <p class="text-sm text-muted-foreground">
                    {{
                        parish.books_count
                            ? 'Кнігі гэтай парафіі па гадах'
                            : 'Кніг пакуль няма'
                    }}
                </p>
                <div class="grid justify-items-start gap-3">
                    <Link :href="bookList(parish.id)" class="archive-button"
                        >Усе кнігі →</Link
                    >
                    <EditPanel
                        title="Дадаць кнігу"
                        reset-on-close
                        variant="ghost"
                        v-slot="{ setProcessing }"
                    >
                        <BookForm
                            :parishes="[parish]"
                            :parish-id="parish.id"
                            @processing="setProcessing"
                        />
                    </EditPanel>
                </div>
            </section>
            <section class="grid content-start gap-4 p-5">
                <h2 class="text-[22px]">Населеныя пункты</h2>
                <p class="font-serif text-3xl text-primary">
                    {{ parish.settlements_count ?? 0 }}
                </p>
                <p class="text-sm text-muted-foreground">
                    Рэвізскія казкі і двары — у сваіх населеных пунктах
                </p>
                <div class="grid justify-items-start gap-3">
                    <Link
                        :href="settlementList(parish.id)"
                        class="archive-button"
                        >Усе населеныя пункты →</Link
                    >
                    <EditPanel
                        title="Дадаць населены пункт"
                        variant="ghost"
                        v-slot="{ setProcessing }"
                    >
                        <SettlementForm
                            :parishes="[parish]"
                            :parish-id="parish.id"
                            @processing="setProcessing"
                        />
                    </EditPanel>
                </div>
            </section>
        </div>
        <Link :href="surnameIndex(parish.id)" class="archive-button"
            >Прозвішчы парафіі ({{ parish.surnames_count ?? 0 }}) →</Link
        >
    </div>
</template>
