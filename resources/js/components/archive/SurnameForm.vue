<script setup lang="ts">
import { useForm } from '@inertiajs/vue3';
import { computed, nextTick, ref, watch } from 'vue';
import { Button } from '@/components/ui/button';
import FormActions from '@/components/archive/FormActions.vue';
import FormFields from '@/components/archive/FormFields.vue';
import ParishSelect from '@/components/archive/ParishSelect.vue';
import { Input } from '@/components/ui/input';
import { store, update, show, index } from '@/routes/archive/surnames';
import {
    store as parishStore,
    update as parishUpdate,
    show as parishShow,
    index as parishIndex,
} from '@/routes/archive/parish-surnames';
import type { Parish, Surname } from '@/types/archive';
const props = defineProps<{
    surname?: Surname;
    parish?: Parish;
    parishes?: Parish[];
}>();
const emit = defineEmits<{ processing: [value: boolean]; saved: [] }>();
const uncertain = ref(false);
const failed = ref(false);
const formElement = ref<HTMLFormElement | null>(null);
const languages = {
    be: 'Па-беларуску',
    ru: 'Па-руску',
    pl: 'Па-польску',
} as const;
const form = useForm({
    name_be: props.surname?.name_be ?? '',
    name_ru: props.surname?.name_ru ?? '',
    name_pl: props.surname?.name_pl ?? '',
    alternative_names: (props.surname?.alternative_names ?? []).map((row) => ({
        name: row.name,
        language: row.language ?? '',
    })),
    parish_ids: props.surname?.parishes?.map((row) => row.id) ?? [],
});
const errorMessages = computed(() => [...new Set(Object.values(form.errors))]);
watch(
    () => form.processing,
    (value) => emit('processing', value),
);
function submit(event: SubmitEvent) {
    const continueAfterSave =
        Boolean(props.parish && !props.surname) &&
        (event.submitter as HTMLButtonElement | null)?.value === 'continue';
    const action = props.parish
        ? props.surname
            ? parishUpdate([props.parish.id, props.surname.id])
            : parishStore(props.parish.id)
        : props.surname
          ? update(props.surname.id)
          : store();
    failed.value = false;
    form.submit(action, {
        preserveScroll: true,
        preserveState: true,
        onSuccess: async () => {
            if (!continueAfterSave) {
                emit('saved');
                return;
            }
            form.reset();
            form.clearErrors();
            await nextTick();
            formElement.value
                ?.querySelector<HTMLInputElement>('#surname-be')
                ?.focus();
        },
        onNetworkError: () => {
            uncertain.value = true;
            return false;
        },
        onHttpException: () => {
            failed.value = true;
            return false;
        },
    });
}
function savedUrl() {
    if (props.parish)
        return props.surname
            ? parishShow.url([props.parish.id, props.surname.id])
            : parishIndex.url(props.parish.id);
    return props.surname ? show.url(props.surname.id) : index.url();
}
</script>
<template>
    <form
        ref="formElement"
        class="flex min-h-0 flex-col gap-4 overflow-hidden"
        @submit.prevent="submit"
    >
        <FormFields>
            <p>
                Патрэбнае хаця б адно асноўнае напісанне. Пераклады можна дадаць
                пазней.
            </p>
            <div
                v-for="(label, language) in languages"
                :key="language"
                class="grid gap-2"
            >
                <label :for="`surname-${language}`">{{ label }}</label>
                <Input
                    :id="`surname-${language}`"
                    v-model="form[`name_${language}`]"
                    maxlength="255"
                />
            </div>
            <fieldset class="grid gap-3">
                <legend class="mb-3">Дадатковыя напісанні</legend>
                <div
                    v-for="(row, position) in form.alternative_names"
                    :key="position"
                    class="grid gap-2 rounded-md border p-3"
                >
                    <Input
                        v-model="row.name"
                        :aria-label="`Напісанне ${position + 1}`"
                        placeholder="Напісанне"
                        required
                        maxlength="255"
                    />
                    <Input
                        v-model="row.language"
                        :aria-label="`Мова напісання ${position + 1}`"
                        placeholder="Мова (неабавязкова)"
                        maxlength="255"
                    />
                    <Button
                        type="button"
                        variant="outline"
                        @click="form.alternative_names.splice(position, 1)"
                        >Прыбраць напісанне {{ position + 1 }}</Button
                    >
                </div>
                <Button
                    type="button"
                    variant="outline"
                    @click="
                        form.alternative_names.push({ name: '', language: '' })
                    "
                    >Дадаць напісанне</Button
                >
            </fieldset>
            <div v-if="!parish && parishes" class="grid gap-2">
                <label for="surname-parishes">Парафіі</label>
                <ParishSelect
                    id="surname-parishes"
                    v-model="form.parish_ids"
                    :parishes="parishes"
                    :disabled="form.processing"
                    :invalid="Boolean(form.errors.parish_ids)"
                />
                <p v-if="!parishes.length">
                    Парафій пакуль няма. Прозвішча можна захаваць без сувязяў.
                </p>
            </div>
            <div v-if="form.hasErrors" role="alert" class="text-destructive">
                <p v-for="error in errorMessages" :key="error">{{ error }}</p>
            </div>
            <p v-if="failed" role="alert">
                Не ўдалося захаваць. Увод застаўся ў форме; паўтарыце спробу.
            </p>
            <div v-if="uncertain" role="alert" class="grid gap-3">
                <p>
                    Вынік не пацверджаны. Перад паўторам перачытайце захаваны
                    стан. Увод застаўся ў форме.
                </p>
                <a
                    :href="savedUrl()"
                    target="_blank"
                    rel="noopener"
                    class="underline"
                    >Адкрыць захаваны стан у новай укладцы</a
                >
                <Button
                    type="button"
                    variant="outline"
                    @click="uncertain = false"
                    >Захаваны стан перачытаны</Button
                >
            </div>
            <p v-if="form.recentlySuccessful" role="status">
                Прозвішча захаванае.
            </p>
        </FormFields>
        <FormActions :processing="form.processing">
            <template v-if="parish && !surname" #secondary>
                <Button
                    type="submit"
                    value="continue"
                    variant="outline"
                    :disabled="form.processing || uncertain"
                    >Захаваць і дадаць наступнае</Button
                >
            </template>
            <Button :disabled="form.processing || uncertain">{{
                form.processing ? 'Захаванне…' : 'Захаваць прозвішча'
            }}</Button>
        </FormActions>
    </form>
</template>
