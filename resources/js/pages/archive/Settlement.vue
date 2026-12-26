<script setup lang="ts">
import { Head, Link, router, useForm } from '@inertiajs/vue3';
import { computed, ref, watch } from 'vue';
import EditPanel from '@/components/archive/EditPanel.vue';
import SettlementForm from '@/components/archive/SettlementForm.vue';
import Heading from '@/components/archive/ArchiveHeading.vue';
import ConfirmDeletion from '@/components/archive/ConfirmDeletion.vue';
import { useArchiveNavigation } from '@/composables/useArchiveNavigation';
import { show as showParish } from '@/routes/archive/parishes';
import { destroy } from '@/routes/archive/settlements';
import type { Parish, Settlement } from '@/types/archive';
import { settlementTypeLabel } from '@/types/archive';

const props = defineProps<{
    parish: Parish;
    settlement: Settlement;
    parishes?: Parish[];
}>();
const { materialList } = useArchiveNavigation();
const parishChoices = ref(props.parishes);
watch(
    () => props.parishes,
    (value) => {
        if (value) parishChoices.value = value;
    },
);
const choicesError = ref(false);
function loadParishes() {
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
const deletion = useForm({});
const deletionDisabledReason = computed(() =>
    (props.settlement.materials_count ?? 0) > 0
        ? 'Выдаленне немагчыма: у населеным пункце ёсць рэвізскія казкі.'
        : undefined,
);
const deletionOutcomeUncertain = ref(false);
function deleteSettlement() {
    if (
        deletionDisabledReason.value ||
        deletion.processing ||
        deletionOutcomeUncertain.value
    )
        return;
    deletion.submit(destroy(props.settlement.id), {
        onNetworkError: () => {
            deletionOutcomeUncertain.value = true;
            return false;
        },
    });
}
</script>
<template>
    <div class="archive-page grid gap-6">
        <Head :title="settlement.name_be" /><Heading
            :title="settlement.name_be"
            :eyebrow="
                settlement.settlement_type
                    ? settlementTypeLabel(settlement.settlement_type)
                    : 'Населены пункт'
            "
        >
            <template #subtitle>
                <p
                    v-if="settlement.note"
                    class="max-w-prose pt-2 text-sm leading-6 whitespace-pre-wrap"
                >
                    {{ settlement.note }}
                </p>
            </template>
            <EditPanel
                title="Рэдагаваць населены пункт"
                variant="outline"
                :loading="!parishChoices"
                :load-error="choicesError"
                @open="loadParishes"
                v-slot="{ setProcessing }"
                ><SettlementForm
                    v-if="parishChoices"
                    :settlement="settlement"
                    :parishes="parishChoices"
                    @processing="setProcessing"
            /></EditPanel>
            <ConfirmDeletion
                :title="`Выдаліць населены пункт «${settlement.name_be}»?`"
                description="Можна выдаліць толькі населены пункт без рэвізскіх казак."
                :processing="deletion.processing"
                :disabled-reason="deletionDisabledReason"
                :uncertain="deletionOutcomeUncertain"
                :errors="deletion.errors"
                @confirm="deleteSettlement"
                >Выдаліць населены пункт</ConfirmDeletion
            >
        </Heading>
        <section
            v-if="settlement.alternative_names?.length"
            class="grid gap-2 text-sm leading-6"
        >
            <p class="font-medium text-muted-foreground">
                Альтэрнатыўныя назвы
            </p>
            <ul class="flex flex-wrap gap-2">
                <li
                    v-for="(
                        alternative, position
                    ) in settlement.alternative_names"
                    :key="position"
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
        <div
            class="archive-paper grid divide-y sm:grid-cols-2 sm:divide-x sm:divide-y-0"
        >
            <section class="grid content-start gap-4 p-5">
                <h2 class="text-[22px]">Парафія</h2>
                <p class="font-serif text-3xl text-primary">
                    {{ parish.name_be }}
                </p>
                <Link
                    :href="showParish(parish.id)"
                    class="archive-button justify-self-start"
                    >Да парафіі →</Link
                >
            </section>
            <section class="grid content-start gap-4 p-5">
                <h2 class="text-[22px]">Рэвізскія казкі</h2>
                <p class="font-serif text-3xl text-primary">
                    {{ settlement.materials_count ?? 0 }}
                </p>
                <Link
                    :href="materialList(settlement.id)"
                    class="archive-button justify-self-start"
                    >Усе рэвізскія казкі →</Link
                >
            </section>
        </div>
    </div>
</template>
