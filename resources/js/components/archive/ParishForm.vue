<script setup lang="ts">
import { X } from '@lucide/vue';
import { useForm, usePage } from '@inertiajs/vue3';
import { ref, watch } from 'vue';
import InputError from '@/components/InputError.vue';
import { Button } from '@/components/ui/button';
import FormActions from '@/components/archive/FormActions.vue';
import FormFields from '@/components/archive/FormFields.vue';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import { index, show, store, update } from '@/routes/archive/parishes';
import { parishConfessions } from '@/types/archive';
import type { Parish } from '@/types/archive';
const props = defineProps<{ parish?: Parish }>();
const emit = defineEmits<{ processing: [value: boolean] }>();
const uncertain = ref(false);
const confessionOptions = usePage().props.archiveOptions?.confessions ?? [];
const form = useForm({
    name_be: props.parish?.name_be ?? '',
    alternative_names: (props.parish?.alternative_names ?? []).map((name) => ({
        name: name.name,
        language: name.language ?? '',
    })),
    confessions: parishConfessions(props.parish),
    note: props.parish?.note ?? '',
});
watch(
    () => form.processing,
    (value) => emit('processing', value),
);
function submit() {
    form.submit(props.parish ? update(props.parish.id) : store(), {
        preserveScroll: true,
        onNetworkError: () => {
            uncertain.value = true;
            return false;
        },
    });
}
</script>
<template>
    <form
        class="flex min-h-0 flex-col gap-4 overflow-hidden"
        @submit.prevent="submit"
    >
        <FormFields>
            <div class="grid gap-2">
                <Label for="parish-name"
                    >Назва па-беларуску
                    <span class="text-primary" aria-hidden="true"
                        >*</span
                    ></Label
                ><Input
                    id="parish-name"
                    v-model="form.name_be"
                    required
                /><InputError :message="form.errors.name_be" />
            </div>
            <fieldset class="grid gap-3">
                <legend class="mb-3 text-sm leading-none font-medium">
                    Альтэрнатыўныя назвы
                </legend>
                <div
                    v-for="(alternative, index) in form.alternative_names"
                    :key="index"
                    class="grid grid-cols-[minmax(0,1fr)_2.25rem] items-center gap-2 sm:grid-cols-[minmax(0,1fr)_120px_2.25rem]"
                >
                    <div class="relative min-w-0">
                        <Input
                            class="pr-7"
                            v-model="alternative.name"
                            required
                            :aria-label="`Альтэрнатыўная назва ${index + 1}`"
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
                        :aria-label="`Мова назвы ${index + 1}`"
                        placeholder="Мова"
                    /><Button
                        type="button"
                        variant="outline"
                        size="icon"
                        class="col-start-2 row-span-2 row-start-1 sm:col-start-3 sm:row-span-1"
                        :aria-label="`Прыбраць назву ${index + 1}`"
                        @click="form.alternative_names.splice(index, 1)"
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
            <fieldset class="grid gap-3">
                <legend class="mb-3 text-sm leading-none font-medium">
                    Канфесіі
                </legend>
                <div
                    v-for="(period, position) in form.confessions"
                    :key="position"
                    class="grid grid-cols-[minmax(0,1fr)_2.25rem] items-center gap-2 sm:grid-cols-[minmax(0,1fr)_120px_2.25rem]"
                >
                    <div class="relative min-w-0">
                        <select
                            :id="`confession-${position}`"
                            v-model="period.confession"
                            :aria-label="`Канфесія ${position + 1}`"
                            required
                            class="h-9 w-full min-w-0 rounded-md border bg-background px-3 pr-10 text-sm"
                        >
                            <option value="" disabled>Канфесія</option>
                            <option
                                v-if="
                                    period.confession &&
                                    !confessionOptions.includes(
                                        period.confession,
                                    )
                                "
                                :value="period.confession"
                            >
                                {{ period.confession }}
                            </option>
                            <option
                                v-for="option in confessionOptions"
                                :key="option"
                                :value="option"
                            >
                                {{ option }}
                            </option></select
                        ><span
                            class="pointer-events-none absolute top-1/2 right-7 -translate-y-1/2 text-primary"
                            aria-hidden="true"
                            >*</span
                        >
                    </div>
                    <Input
                        :id="`confession-year-${position}`"
                        class="col-start-1 row-start-2 sm:col-start-2 sm:row-start-1"
                        :aria-label="`Год пачатку канфесіі ${position + 1}`"
                        :model-value="period.from_year ?? ''"
                        @update:model-value="
                            period.from_year = $event === '' ? null : $event
                        "
                        type="number"
                        min="1"
                        max="9999"
                        placeholder="Год"
                    />
                    <Button
                        type="button"
                        variant="outline"
                        size="icon"
                        class="col-start-2 row-span-2 row-start-1 sm:col-start-3 sm:row-span-1"
                        :aria-label="`Прыбраць канфесію ${position + 1}`"
                        @click="form.confessions.splice(position, 1)"
                        ><X class="size-4" aria-hidden="true"
                    /></Button>
                </div>
                <Button
                    type="button"
                    variant="outline"
                    @click="
                        form.confessions.push({
                            confession: '',
                            from_year: null,
                        })
                    "
                    class="w-fit"
                    >Дадаць канфесію</Button
                >
            </fieldset>
            <div class="grid gap-2">
                <Label for="parish-note">Заўвага</Label
                ><textarea
                    id="parish-note"
                    v-model="form.note"
                    class="min-h-24 rounded-md border bg-background p-3"
                />
            </div>
            <div v-if="form.hasErrors" role="alert" class="text-destructive">
                <p v-for="(error, key) in form.errors" :key="key">
                    {{ error }}
                </p>
            </div>
            <a
                v-if="uncertain"
                :href="parish ? show.url(parish.id) : index.url()"
                target="_blank"
                rel="noopener"
                class="underline"
                >Адкрыць захаваны стан у новай укладцы</a
            >
            <p v-if="uncertain" role="alert">
                Вынік не пацверджаны. Перад паўторам адкрыйце архіў у новай
                укладцы і перачытайце захаваны стан. Увод застаўся ў гэтай
                форме.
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
                Парафія захаваная.
            </p>
        </FormFields>
        <FormActions :processing="form.processing">
            <Button :disabled="form.processing || uncertain">{{
                form.processing ? 'Захаванне…' : 'Захаваць парафію'
            }}</Button>
        </FormActions>
    </form>
</template>
