<script setup lang="ts">
import { Head, router, useForm } from '@inertiajs/vue3';
import { computed, ref, watch } from 'vue';
import EditPanel from '@/components/archive/EditPanel.vue';
import RecordForm from '@/components/archive/RecordForm.vue';
import Heading from '@/components/archive/ArchiveHeading.vue';
import FormActions from '@/components/archive/FormActions.vue';
import { Button } from '@/components/ui/button';
import {
    Dialog,
    DialogContent,
    DialogDescription,
    DialogHeader,
    DialogTitle,
    DialogTrigger,
} from '@/components/ui/dialog';
import {
    destroy as destroyHousehold,
    show as showHousehold,
} from '@/routes/archive/households';
import {
    destroy as destroyMetric,
    show as showMetric,
} from '@/routes/archive/records';
import { dateEvents, recordTitles } from '@/types/archive';
import type { ArchiveRecord, Book, RevisionMaterial } from '@/types/archive';

const props = defineProps<{
    book?: Book;
    material?: RevisionMaterial;
    record: ArchiveRecord;
    books?: Book[];
    materials?: RevisionMaterial[];
}>();
const revisionMode = computed(() => Boolean(props.material));
const sourceParentId = computed(() => props.material?.id ?? props.book?.id);
const householdSubtitle = computed(() => {
    const material = props.material;
    if (!material) return undefined;

    return [
        material.year === null ? 'Год невядомы' : `${material.year} год`,
        material.settlement?.name_be,
        material.settlement?.parish?.name_be,
    ]
        .filter(Boolean)
        .join(' · ');
});
const bookChoices = ref(props.books);
const materialChoices = ref(props.materials);
const choices = computed(() =>
    revisionMode.value ? materialChoices.value : bookChoices.value,
);
watch(
    () => props.books,
    (value) => {
        if (value) bookChoices.value = value;
    },
);
watch(
    () => props.materials,
    (value) => {
        if (value) materialChoices.value = value;
    },
);
const choicesError = ref(false);
function loadChoices() {
    if (!choices.value)
        router.reload({
            only: [revisionMode.value ? 'materials' : 'books'],
            onNetworkError: () => {
                choicesError.value = true;
                return false;
            },
            onSuccess: () => {
                choicesError.value = false;
            },
        });
}
const variants = {
    transcription: 'Транскрыпцыя',
    translation: 'Пераклад',
} as const;
type TextVariant = keyof typeof variants;
const availableVariants = computed(() =>
    (Object.keys(variants) as TextVariant[]).filter((key) =>
        Boolean(props.record.texts[key]),
    ),
);
const recordTitle = computed(
    () =>
        `${recordTitles[props.record.record_kind]}${revisionMode.value && props.record.household_number ? ` № ${props.record.household_number}` : ''}`,
);
const deletion = useForm({
    confirmed: true,
});
const deletionOutcomeUncertain = ref(false);
const deleteOpen = ref(false);
const currentUrl = computed(() =>
    revisionMode.value && props.material
        ? showHousehold.url({
              material: props.material.id,
              record: props.record.id,
          })
        : props.book
          ? showMetric.url({ book: props.book.id, record: props.record.id })
          : '#',
);
function deleteArchiveRecord() {
    const url =
        revisionMode.value && props.material
            ? destroyHousehold({
                  material: props.material.id,
                  record: props.record.id,
              })
            : props.book
              ? destroyMetric({ book: props.book.id, record: props.record.id })
              : null;
    if (!url) return;
    deletion.submit(url, {
        preserveScroll: true,
        onNetworkError: () => {
            deletionOutcomeUncertain.value = true;
            return false;
        },
    });
}
</script>
<template>
    <div class="archive-page grid gap-5">
        <Head :title="recordTitle" />
        <Heading
            :title="recordTitle"
            :description="
                revisionMode
                    ? householdSubtitle
                    : book
                      ? `Метрычная кніга ${book.year}`
                      : undefined
            "
            :eyebrow="revisionMode ? 'Двор' : 'Акт'"
        >
            <EditPanel
                title="Рэдагаваць запіс"
                variant="outline"
                :loading="!choices"
                :load-error="choicesError"
                @open="loadChoices"
                v-slot="{ setProcessing, closeAfterSave }"
                ><RecordForm
                    v-if="choices && sourceParentId !== undefined"
                    :key="record.id"
                    :record="record"
                    :source="revisionMode ? 'revision' : 'metric'"
                    :parent-id="sourceParentId"
                    :books="bookChoices"
                    :materials="materialChoices"
                    @processing="setProcessing"
                    @saved="closeAfterSave"
            /></EditPanel>
            <Dialog
                :open="deleteOpen"
                @update:open="
                    (value) => {
                        if (!deletion.processing) deleteOpen = value;
                    }
                "
                ><DialogTrigger as-child
                    ><Button variant="destructive">{{
                        revisionMode ? 'Выдаліць двор' : 'Выдаліць акт'
                    }}</Button></DialogTrigger
                ><DialogContent
                    class="archive-shell [&>*]:min-w-0"
                    @escape-key-down="
                        (event) => {
                            if (deletion.processing) event.preventDefault();
                        }
                    "
                    @interact-outside="
                        (event) => {
                            if (deletion.processing) event.preventDefault();
                        }
                    "
                    ><DialogHeader
                        ><DialogTitle
                            >Выдаліць
                            {{ revisionMode ? 'двор' : 'акт' }}?</DialogTitle
                        ><DialogDescription>{{
                            revisionMode
                                ? 'Двор будзе выдалены цалкам. Аднаўленне немагчымае.'
                                : 'Запіс будзе прыбраны з рабочага архіва. Аднаўленне не прадугледжанае.'
                        }}</DialogDescription></DialogHeader
                    >
                    <p
                        v-for="(error, key) in deletion.errors"
                        :key="key"
                        role="alert"
                        class="text-destructive"
                    >
                        {{ error }}
                    </p>
                    <a
                        v-if="deletion.hasErrors"
                        :href="currentUrl"
                        target="_blank"
                        rel="noopener"
                        class="underline"
                        >Прачытаць актуальны стан у новай укладцы</a
                    >
                    <div
                        v-if="deletionOutcomeUncertain"
                        role="alert"
                        class="grid gap-2"
                    >
                        <p>
                            Вынік не пацверджаны. Перад паўторам перачытайце
                            захаваны стан. Выдаленне магло завяршыцца.
                        </p>
                        <a
                            :href="currentUrl"
                            target="_blank"
                            rel="noopener"
                            class="underline"
                            >Адкрыць стан у новай укладцы</a
                        ><Button
                            type="button"
                            variant="outline"
                            @click="deletionOutcomeUncertain = false"
                            >Захаваны стан перачытаны</Button
                        >
                    </div>
                    <FormActions :processing="deletion.processing">
                        <Button
                            variant="destructive"
                            :disabled="
                                deletion.processing || deletionOutcomeUncertain
                            "
                            @click="deleteArchiveRecord"
                            >Выдаліць</Button
                        ></FormActions
                    ></DialogContent
                ></Dialog
            >
        </Heading>
        <dl v-if="!revisionMode" class="flex flex-wrap gap-x-8 gap-y-4 text-sm">
            <div class="grid gap-2">
                <dt class="archive-eyebrow">Даты падзей</dt>
                <dd v-if="!record.dates.length">Невядомыя</dd>
                <dd v-for="(date, i) in record.dates" :key="i">
                    {{ dateEvents[date.event] }}: {{ date.day ?? '?' }}.{{
                        date.month ?? '?'
                    }}.{{ date.year ?? '?' }}
                </dd>
            </div>
        </dl>
        <article
            class="archive-paper min-w-0 p-5 sm:p-6"
            aria-label="Тэкст запісу"
        >
            <div
                v-if="availableVariants.length"
                class="grid gap-6"
                :class="availableVariants.length > 1 ? 'md:grid-cols-2' : ''"
            >
                <section
                    v-for="key in availableVariants"
                    :key="key"
                    class="min-w-0"
                    :aria-label="variants[key]"
                >
                    <h2 class="archive-eyebrow">{{ variants[key] }}</h2>
                    <p
                        class="mt-4 font-serif text-lg leading-[1.85] [overflow-wrap:anywhere] whitespace-pre-wrap"
                    >
                        {{ record.texts[key] }}
                    </p>
                </section>
            </div>
            <p v-else class="text-sm text-muted-foreground">
                Тэкст не зададзены.
            </p>
        </article>
        <section class="grid gap-2">
            <h2 class="archive-eyebrow">Архіўная спасылка</h2>
            <p class="text-sm whitespace-pre-wrap">
                {{ record.citation ?? 'Не дададзеная' }}
            </p>
        </section>
        <section v-if="record.note" class="grid gap-2">
            <h2 class="archive-eyebrow">Заўвага</h2>
            <p class="text-sm whitespace-pre-wrap">{{ record.note }}</p>
        </section>
    </div>
</template>
