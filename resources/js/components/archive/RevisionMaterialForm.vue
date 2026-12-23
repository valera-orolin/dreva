<script setup lang="ts">
import { useForm } from '@inertiajs/vue3';
import { computed, ref, watch } from 'vue';
import { Button } from '@/components/ui/button';
import FormActions from '@/components/archive/FormActions.vue';
import FormFields from '@/components/archive/FormFields.vue';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import { index, show, store, update } from '@/routes/archive/materials';
import type { RevisionMaterial, Settlement } from '@/types/archive';

const props = defineProps<{
    settlement: Settlement;
    material?: RevisionMaterial;
}>();
const emit = defineEmits<{ processing: [value: boolean] }>();
const uncertain = ref(false);
const form = useForm({
    year: props.material?.year ?? '',
});
const recoveryUrl = computed(() =>
    props.material
        ? show.url(props.material.id)
        : index.url(props.settlement.id),
);
watch(
    () => form.processing,
    (value) => emit('processing', value),
);
function submit() {
    form.submit(
        props.material ? update(props.material.id) : store(props.settlement.id),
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
            <p>
                Населены пункт:
                <strong>{{ settlement.name_be }}</strong> ·
                {{ settlement.parish?.name_be ?? 'парафія не пазначаная' }}
            </p>
            <div class="grid gap-2">
                <Label for="material-year">Год рэвізіі</Label
                ><Input
                    id="material-year"
                    v-model="form.year"
                    type="number"
                    min="1"
                    max="9999"
                    placeholder="Год"
                />
            </div>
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
                Вынік не пацверджаны. Перад паўторам перачытайце захаваны стан.
                Увод застаўся ў гэтай форме.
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
                Рэвізская казка захаваная.
            </p>
        </FormFields>
        <FormActions :processing="form.processing">
            <Button :disabled="form.processing || uncertain">{{
                form.processing ? 'Захаванне…' : 'Захаваць рэвізскую казку'
            }}</Button>
        </FormActions>
    </form>
</template>
