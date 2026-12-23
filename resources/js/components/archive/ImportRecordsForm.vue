<script setup lang="ts">
import { useForm } from '@inertiajs/vue3';
import { ref, watch } from 'vue';
import FormActions from '@/components/archive/FormActions.vue';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import {
    importMethod as importRecords,
    importPreview,
    show,
} from '@/routes/archive/books';
import { dateEvents, recordTitles } from '@/types/archive';

const recordKinds = {
    birth: 'BirthBaptism',
    marriage: 'Marriage',
    death: 'DeathBurial',
} as const;
const dateKinds = {
    birth: 'Birth',
    baptism: 'Baptism',
    marriage: 'Marriage',
    death: 'Death',
    burial: 'Burial',
    record: 'Unspecified',
} as const;
type ImportRecord = {
    type: keyof typeof recordKinds;
    transcription: string;
    translation: string;
    source: string;
    dates: { type: keyof typeof dateKinds; date: string }[];
};
const textVariants = {
    translation: 'Пераклад',
    transcription: 'Транскрыпцыя',
} as const;
const props = defineProps<{ bookId: number }>();
const emit = defineEmits<{
    processing: [value: boolean];
    saved: [count: number];
    cancel: [];
}>();
const form = useForm<{ file: File | null }>({ file: null });
const preview = ref<ImportRecord[] | null>(null);
const uncertain = ref(false);
watch(
    () => form.processing,
    (value) => emit('processing', value),
);

function selectFile(event: Event) {
    form.file = (event.target as HTMLInputElement).files?.[0] ?? null;
    preview.value = null;
    uncertain.value = false;
    form.clearErrors();
}

function submit() {
    if (!form.file || form.processing) return;
    if (!preview.value) {
        form.submit(importPreview(props.bookId), {
            onSuccess: (page) => {
                preview.value = page.flash.importPreview as ImportRecord[];
            },
            onNetworkError: () => {
                form.setError(
                    'file',
                    'Не ўдалося праверыць файл. Паспрабуйце зноў.',
                );
                return false;
            },
        });
        return;
    }

    form.submit(importRecords(props.bookId), {
        onSuccess: (page) => emit('saved', Number(page.flash.importedRecords)),
        onError: () => {
            preview.value = null;
        },
        onNetworkError: () => {
            uncertain.value = true;
            return false;
        },
    });
}

function cancel() {
    if (form.processing) return;
    form.reset();
    preview.value = null;
    emit('cancel');
}
</script>

<template>
    <form
        class="flex min-h-0 flex-col gap-4 overflow-hidden"
        :class="preview ? 'h-[calc(100svh-9rem)]' : undefined"
        @submit.prevent="submit"
    >
        <template v-if="!preview">
            <p class="text-sm text-muted-foreground">
                Спачатку праверым фармат файла і адсутнасць дублікатаў
                транскрыпцыі ці перакладу. Пасля праверкі вы зможаце праглядзець
                усе запісы і пацвердзіць іх даданне ў гэтую кнігу.
            </p>
            <label for="records-json">JSON-файл (да 10 МБ)</label>
            <Input
                id="records-json"
                type="file"
                accept=".json,application/json"
                :disabled="form.processing"
                @change="selectFile"
            />
        </template>
        <template v-else>
            <div class="grid shrink-0 gap-1">
                <h3 class="font-serif text-xl">Папярэдні прагляд</h3>
                <p class="text-sm text-muted-foreground" role="status">
                    {{ form.file?.name }} · Запісаў: {{ preview.length }}.
                    Дублікатаў не знойдзена. Запісы яшчэ не захаваныя.
                </p>
            </div>
            <ol
                class="archive-paper archive-dialog-scroll min-h-0 flex-1 divide-y overflow-y-auto"
                aria-label="Запісы для імпарту"
                tabindex="0"
            >
                <li
                    v-for="(record, index) in preview"
                    :key="index"
                    class="grid gap-3 p-4 text-sm"
                >
                    <div
                        class="flex flex-wrap items-baseline justify-between gap-2"
                    >
                        <h4 class="font-semibold text-primary">
                            {{ index + 1 }}.
                            {{ recordTitles[recordKinds[record.type]] }}
                        </h4>
                        <span
                            v-if="!record.dates.length"
                            class="text-muted-foreground"
                            >Дата невядомая</span
                        >
                        <dl v-else class="flex flex-wrap gap-x-4 gap-y-1">
                            <div
                                v-for="(date, dateIndex) in record.dates"
                                :key="dateIndex"
                                class="flex gap-1"
                            >
                                <dt class="text-muted-foreground">
                                    {{ dateEvents[dateKinds[date.type]] }}:
                                </dt>
                                <dd>{{ date.date }}</dd>
                            </div>
                        </dl>
                    </div>
                    <p class="break-words whitespace-pre-wrap">
                        <span class="text-muted-foreground">Крыніца: </span
                        >{{ record.source }}
                    </p>
                    <div class="grid gap-3 sm:grid-cols-2">
                        <div
                            v-for="(label, variant) in textVariants"
                            :key="variant"
                            class="min-w-0"
                        >
                            <details
                                v-if="record[variant].length > 180"
                                class="group"
                            >
                                <summary
                                    class="cursor-pointer marker:text-muted-foreground"
                                >
                                    <span class="text-muted-foreground">{{
                                        label
                                    }}</span>
                                    <span
                                        class="mt-1 block break-words whitespace-pre-wrap group-open:hidden"
                                        >{{
                                            record[variant].slice(0, 180)
                                        }}…</span
                                    >
                                </summary>
                                <p class="mt-1 break-words whitespace-pre-wrap">
                                    {{ record[variant] }}
                                </p>
                            </details>
                            <template v-else>
                                <p class="text-muted-foreground">
                                    {{ label }}
                                </p>
                                <p class="mt-1 break-words whitespace-pre-wrap">
                                    {{ record[variant] }}
                                </p>
                            </template>
                        </div>
                    </div>
                </li>
            </ol>
        </template>
        <p v-for="(error, key) in form.errors" :key="key" role="alert">
            {{ error }}
        </p>
        <p v-if="form.progress && form.processing" role="status">
            Загрузка: {{ form.progress.percentage }}%
        </p>
        <p v-if="uncertain" role="alert">
            Вынік не пацверджаны. Праверце спіс запісаў перад паўторам.
            <a
                :href="show.url(bookId)"
                target="_blank"
                rel="noopener"
                class="underline"
                >Адкрыць кнігу ў новай укладцы</a
            >. Паўторны імпарт таго ж файла будзе адхілены, калі запісы ўжо
            захаваныя.
        </p>
        <FormActions :processing="form.processing" @cancel="cancel">
            <Button :disabled="!form.file || form.processing">
                {{
                    form.processing
                        ? preview
                            ? 'Даданне…'
                            : 'Праверка…'
                        : preview
                          ? `Дадаць усе запісы (${preview.length})`
                          : 'Папярэдні прагляд'
                }}
            </Button>
        </FormActions>
    </form>
</template>
