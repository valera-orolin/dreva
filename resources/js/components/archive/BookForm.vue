<script setup lang="ts">
import { useForm } from '@inertiajs/vue3';
import { computed, ref, watch } from 'vue';
import { Button } from '@/components/ui/button';
import FormActions from '@/components/archive/FormActions.vue';
import FormFields from '@/components/archive/FormFields.vue';
import ParishSelect from '@/components/archive/ParishSelect.vue';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import { show, store, update } from '@/routes/archive/books';
import { index as parishesIndex } from '@/routes/archive/parishes';
import type { Book, Parish } from '@/types/archive';
const props = defineProps<{
    book?: Book;
    parishes: Parish[];
    parishId?: number;
}>();
const emit = defineEmits<{ processing: [value: boolean] }>();
const uncertain = ref(false);
const form = useForm({
    parish_id: props.book?.parish_id ?? props.parishId ?? '',
    year: props.book?.year ?? '',
    confirm_impact: false,
});
const selectedParishIds = computed({
    get: () => (form.parish_id ? [Number(form.parish_id)] : []),
    set: (ids: number[]) => {
        form.parish_id = ids[0] ?? '';
    },
});
const changed = computed(
    () =>
        props.book &&
        (Number(form.parish_id) !== props.book.parish_id ||
            Number(form.year) !== props.book.year),
);
const errors = computed(() => form.errors as Record<string, string>);
watch(
    () => form.processing,
    (value) => emit('processing', value),
);
function submit() {
    form.submit(props.book ? update(props.book.id) : store(), {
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
                <Label for="book-parish"
                    >Парафія
                    <span class="text-primary" aria-hidden="true"
                        >*</span
                    ></Label
                >
                <ParishSelect
                    id="book-parish"
                    v-model="selectedParishIds"
                    :parishes="parishes"
                    :multiple="false"
                    :disabled="form.processing"
                    :invalid="Boolean(form.errors.parish_id)"
                    required
                />
            </div>
            <div class="grid gap-2">
                <Label for="book-year"
                    >Каляндарны год
                    <span class="text-primary" aria-hidden="true"
                        >*</span
                    ></Label
                ><Input
                    id="book-year"
                    v-model="form.year"
                    type="number"
                    min="1"
                    max="9999"
                    required
                />
            </div>
            <label
                v-if="
                    changed &&
                    (book?.total_records_count ?? book?.records_count ?? 1) > 0
                "
                class="flex items-start gap-2 rounded-md border p-3"
                ><input
                    v-model="form.confirm_impact"
                    type="checkbox"
                    class="mt-1"
                />Змена парафіі або года ўплывае на групаванне ўсіх запісаў
                кнігі. Пацвярджаю змену.</label
            >
            <div v-if="form.hasErrors" role="alert" class="text-destructive">
                <p v-for="(error, key) in errors" :key="key">
                    <a
                        v-if="
                            key === 'existing_book' &&
                            /^https?:\/\/|^\//.test(error)
                        "
                        :href="error"
                        target="_blank"
                        rel="noopener"
                        class="underline"
                        >Адкрыць існую кнігу ў новай укладцы</a
                    ><template v-else>{{ error }}</template>
                </p>
            </div>
            <a
                v-if="uncertain"
                :href="book ? show.url(book.id) : parishesIndex.url()"
                target="_blank"
                rel="noopener"
                class="underline"
                >Адкрыць захаваны стан у новай укладцы</a
            >
            <p v-if="uncertain" role="alert">
                Вынік не пацверджаны. Перад паўторам перачытайце захаваны стан у
                новай укладцы. Увод застаўся тут.
            </p>
            <p v-if="uncertain && book">
                Калі захаваная версія ўжо змянілася, гэтая старая форма не зможа
                яе перапісаць. Адкрыйце рэдагаванне актуальнай кнігі ў новай
                укладцы і перанясіце туды патрэбныя праўкі з гэтага чарнавіка.
            </p>
            <Button
                class="w-fit"
                v-if="uncertain"
                type="button"
                variant="outline"
                @click="uncertain = false"
                >Захаваны стан перачытаны</Button
            >
            <p v-if="form.recentlySuccessful" role="status">Кніга захаваная.</p>
        </FormFields>
        <FormActions :processing="form.processing">
            <Button :disabled="form.processing || uncertain">{{
                form.processing ? 'Захаванне…' : 'Захаваць кнігу'
            }}</Button>
        </FormActions>
    </form>
</template>
