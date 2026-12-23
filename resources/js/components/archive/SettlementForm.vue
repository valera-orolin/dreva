<script setup lang="ts">
import { X } from '@lucide/vue';
import { useForm, usePage } from '@inertiajs/vue3';
import { computed, ref, watch } from 'vue';
import { Button } from '@/components/ui/button';
import FormActions from '@/components/archive/FormActions.vue';
import FormFields from '@/components/archive/FormFields.vue';
import ParishSelect from '@/components/archive/ParishSelect.vue';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import { index, show, store, update } from '@/routes/archive/settlements';
import type { Parish, Settlement } from '@/types/archive';
import { settlementTypeLabel } from '@/types/archive';

const props = defineProps<{
    settlement?: Settlement;
    parishes: Parish[];
    parishId?: number;
}>();
const emit = defineEmits<{ processing: [value: boolean] }>();
const uncertain = ref(false);
const legacySettlementType = props.settlement?.settlement_type ?? '';
const settlementTypes = usePage().props.archiveOptions?.settlementTypes ?? [];
const form = useForm({
    parish_id: props.settlement?.parish_id ?? props.parishId ?? '',
    name_be: props.settlement?.name_be ?? '',
    alternative_names: (props.settlement?.alternative_names ?? []).map(
        (name) => ({
            name: name.name,
            language: name.language ?? '',
        }),
    ),
    settlement_type:
        settlementTypes.find(
            (option) =>
                option.value ===
                props.settlement?.settlement_type?.toLocaleLowerCase(),
        )?.value ??
        props.settlement?.settlement_type ??
        '',
    note: props.settlement?.note ?? '',
    confirm_impact: false,
});
const changedParish = computed(
    () =>
        props.settlement &&
        Number(form.parish_id) !== props.settlement.parish_id,
);
const selectedParishIds = computed({
    get: () => (form.parish_id ? [Number(form.parish_id)] : []),
    set: (ids: number[]) => {
        form.parish_id = ids[0] ?? '';
    },
});
const needsImpactConfirmation = computed(
    () => changedParish.value && (props.settlement?.materials_count ?? 0) > 0,
);
const recoveryUrl = computed(() =>
    props.settlement
        ? show.url(props.settlement.id)
        : index.url(props.parishId ?? Number(form.parish_id)),
);
watch(
    () => form.processing,
    (value) => emit('processing', value),
);
function submit() {
    form.submit(
        props.settlement
            ? update(props.settlement.id)
            : store(props.parishId ?? Number(form.parish_id)),
        {
            preserveScroll: true,
            onNetworkError: () => {
                uncertain.value = true;
                return false;
            },
        },
    );
}
</script>
<template>
    <form
        class="flex min-h-0 flex-col gap-4 overflow-hidden"
        @submit.prevent="submit"
    >
        <FormFields>
            <div class="grid gap-2">
                <Label for="settlement-name"
                    >Асноўная назва па-беларуску
                    <span class="text-primary" aria-hidden="true"
                        >*</span
                    ></Label
                ><Input id="settlement-name" v-model="form.name_be" required />
            </div>
            <div class="grid gap-2">
                <Label for="settlement-parish"
                    >Парафія
                    <span class="text-primary" aria-hidden="true"
                        >*</span
                    ></Label
                >
                <ParishSelect
                    id="settlement-parish"
                    v-model="selectedParishIds"
                    :parishes="parishes"
                    :multiple="false"
                    :disabled="form.processing"
                    :invalid="Boolean(form.errors.parish_id)"
                    required
                />
            </div>
            <fieldset class="grid gap-3">
                <legend class="mb-3 text-sm leading-none font-medium">
                    Альтэрнатыўныя назвы
                </legend>
                <div
                    v-for="(alternative, position) in form.alternative_names"
                    :key="position"
                    class="grid grid-cols-[minmax(0,1fr)_2.25rem] items-center gap-2 sm:grid-cols-[minmax(0,1fr)_120px_2.25rem]"
                >
                    <div class="relative min-w-0">
                        <Input
                            class="pr-7"
                            v-model="alternative.name"
                            required
                            :aria-label="`Альтэрнатыўная назва ${position + 1}`"
                            placeholder="Назва"
                        /><span
                            class="pointer-events-none absolute top-1/2 right-3 -translate-y-1/2 text-primary"
                            aria-hidden="true"
                            >*</span
                        >
                    </div>
                    <Input
                        class="col-start-1 row-start-2 sm:col-start-2 sm:row-start-1"
                        v-model="alternative.language"
                        :aria-label="`Мова назвы ${position + 1}`"
                        placeholder="Мова"
                    /><Button
                        type="button"
                        variant="outline"
                        size="icon"
                        class="col-start-2 row-span-2 row-start-1 sm:col-start-3 sm:row-span-1"
                        :aria-label="`Прыбраць назву ${position + 1}`"
                        @click="form.alternative_names.splice(position, 1)"
                        ><X class="size-4" aria-hidden="true"
                    /></Button>
                </div>
                <Button
                    type="button"
                    variant="outline"
                    class="w-fit"
                    @click="
                        form.alternative_names.push({ name: '', language: '' })
                    "
                    >Дадаць назву</Button
                >
            </fieldset>
            <div class="grid gap-2">
                <Label for="settlement-type">Тып населенага пункта</Label
                ><select
                    id="settlement-type"
                    v-model="form.settlement_type"
                    class="h-9 w-full min-w-0 rounded-md border bg-background px-3 text-sm"
                >
                    <option value="">Тып не пазначаны</option>
                    <option
                        v-if="
                            legacySettlementType &&
                            !settlementTypes.some(
                                (option) =>
                                    option.value ===
                                    legacySettlementType.toLocaleLowerCase(),
                            )
                        "
                        :value="legacySettlementType"
                    >
                        {{ settlementTypeLabel(legacySettlementType) }} (ранейшы
                        тып)
                    </option>
                    <option
                        v-for="option in settlementTypes"
                        :key="option.value"
                        :value="option.value"
                    >
                        {{ option.label }}
                    </option>
                </select>
            </div>
            <div class="grid gap-2">
                <Label for="settlement-note">Заўвага</Label
                ><textarea
                    id="settlement-note"
                    v-model="form.note"
                    class="min-h-24 rounded-md border bg-background p-3"
                />
            </div>
            <label
                v-if="needsImpactConfirmation"
                class="flex items-start gap-2 rounded-md border p-3"
                ><input
                    v-model="form.confirm_impact"
                    type="checkbox"
                    class="mt-1"
                />Змена парафіі мяняе даследчую прыналежнасць ўсіх рэвізскіх
                казак гэтага населенага пункта. Пацвярджаю змену.</label
            >
            <div v-if="form.hasErrors" role="alert" class="text-destructive">
                <p v-for="(error, key) in form.errors" :key="key">
                    {{ error }}
                </p>
            </div>
            <a
                v-if="uncertain"
                :href="recoveryUrl"
                target="_blank"
                rel="noopener"
                class="underline"
                >Адкрыць захаваны стан у новай укладцы</a
            >
            <p v-if="uncertain" role="alert">
                Вынік не пацверджаны. Перад паўторам перачытайце захаваны стан у
                новай укладцы. Увод застаўся тут.
            </p>
            <Button
                class="w-fit"
                v-if="uncertain"
                type="button"
                variant="outline"
                @click="uncertain = false"
                >Захаваны стан перачытаны</Button
            >
            <p v-if="form.recentlySuccessful" role="status">
                Населены пункт захаваны.
            </p>
        </FormFields>
        <FormActions :processing="form.processing">
            <Button :disabled="form.processing || uncertain">{{
                form.processing ? 'Захаванне…' : 'Захаваць населены пункт'
            }}</Button>
        </FormActions>
    </form>
</template>
