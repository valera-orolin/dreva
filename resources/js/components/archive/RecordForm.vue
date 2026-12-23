<script setup lang="ts">
import { X } from '@lucide/vue';
import { useForm } from '@inertiajs/vue3';
import { computed, nextTick, ref, shallowRef, watch } from 'vue';
import { Button } from '@/components/ui/button';
import FormActions from '@/components/archive/FormActions.vue';
import FormFields from '@/components/archive/FormFields.vue';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import { show as showBook } from '@/routes/archive/books';
import {
    show as showHousehold,
    store as storeHousehold,
    update as updateHousehold,
} from '@/routes/archive/households';
import { show as showMaterial } from '@/routes/archive/materials';
import {
    show as showMetric,
    store as storeMetric,
    update as updateMetric,
} from '@/routes/archive/records';
import { dateEvents, metricRecordKinds } from '@/types/archive';
import type {
    ArchiveRecord,
    Book,
    PartialDate,
    RecordKind,
    RevisionMaterial,
} from '@/types/archive';

const props = defineProps<{
    book?: Book | null;
    books?: Book[];
    material?: RevisionMaterial | null;
    materials?: RevisionMaterial[];
    record?: ArchiveRecord | null;
}>();
const emit = defineEmits<{
    processing: [value: boolean];
    saved: [];
}>();
const revisionMode = computed(() => Boolean(props.material && !props.book));
const uncertain = ref(false);
const formElement = ref<HTMLFormElement | null>(null);
type NextRecord = Pick<
    ArchiveRecord,
    | 'metric_book_id'
    | 'revision_material_id'
    | 'record_kind'
    | 'dates'
    | 'citation'
>;
type SubmittedLocation = Readonly<{
    kind: 'metric' | 'revision';
    originalParentId: number;
    targetParentId: number;
    recordId: number | null;
}>;
const submittedLocation = shallowRef<SubmittedLocation | null>(null);
const recoveryLinks = computed(() =>
    buildRecoveryLinks(submittedLocation.value),
);
function buildRecoveryLinks(submitted: SubmittedLocation | null) {
    if (!submitted) {
        return [];
    }
    if (submitted.kind === 'metric') {
        if (submitted.recordId === null) {
            return [
                {
                    url: showBook.url(submitted.targetParentId),
                    label: 'Адкрыць кнігу, у якую адпраўлены акт',
                },
            ];
        }
        const links = [
            {
                url: showMetric.url({
                    book: submitted.originalParentId,
                    record: submitted.recordId,
                }),
                label: 'Праверыць акт у папярэдняй кнізе',
            },
        ];
        if (submitted.targetParentId !== submitted.originalParentId) {
            links.push({
                url: showMetric.url({
                    book: submitted.targetParentId,
                    record: submitted.recordId,
                }),
                label: 'Праверыць акт у выбранай кнізе',
            });
        }
        return links;
    }
    if (submitted.recordId === null) {
        return [
            {
                url: showMaterial.url(submitted.targetParentId),
                label: 'Адкрыць рэвізскую казку, у якую адпраўлены двор',
            },
        ];
    }
    const links = [
        {
            url: showHousehold.url({
                material: submitted.originalParentId,
                record: submitted.recordId,
            }),
            label: 'Праверыць двор ў папярэдняй рэвізскай казцы',
        },
    ];
    if (submitted.targetParentId !== submitted.originalParentId) {
        links.push({
            url: showHousehold.url({
                material: submitted.targetParentId,
                record: submitted.recordId,
            }),
            label: 'Праверыць двор ў выбранай рэвізскай казцы',
        });
    }
    return links;
}
const form = useForm({
    metric_book_id: props.record?.metric_book_id ?? props.book?.id ?? '',
    revision_material_id:
        props.record?.revision_material_id ?? props.material?.id ?? '',
    record_kind:
        props.record?.record_kind ??
        (revisionMode.value ? ('RevisionHousehold' as RecordKind) : ''),
    household_number: props.record?.household_number ?? '',
    texts: {
        transcription: props.record?.texts.transcription ?? '',
        translation: props.record?.texts.translation ?? '',
    },
    dates: (props.record?.dates ?? []).map((date) => ({
        ...date,
    })) as PartialDate[],
    citation: props.record?.citation ?? '',
    note: props.record?.note ?? '',
    confirm_duplicate: false,
});
const errors = computed(() => form.errors as Record<string, string>);
function defaultDateEvent(kind: string): string {
    if (kind === 'BirthBaptism') return 'Birth';
    if (kind === 'Marriage') return 'Marriage';
    if (kind === 'DeathBurial') return 'Death';
    return 'Unspecified';
}
watch(
    () => form.record_kind,
    (kind, previousKind) => {
        if (revisionMode.value) return;
        const event = defaultDateEvent(kind);
        const date = form.dates[0];
        if (
            previousKind !== undefined &&
            form.dates.length === 1 &&
            date.year === null &&
            date.month === null &&
            date.day === null &&
            date.event === defaultDateEvent(previousKind ?? '')
        ) {
            date.event = event;
        } else if (form.dates.length === 0 && event !== 'Unspecified') {
            form.dates.push({
                event,
                year: null,
                month: null,
                day: null,
            });
        }
    },
    { immediate: true },
);
const currentRecordUrl = computed(() => {
    if (!props.record) return null;
    if (revisionMode.value && props.material) {
        return showHousehold.url({
            material: props.material.id,
            record: props.record.id,
        });
    }
    if (props.book) {
        return showMetric.url({ book: props.book.id, record: props.record.id });
    }
    return null;
});
watch(
    () => [form.texts.transcription, form.texts.translation],
    () => {
        form.confirm_duplicate = false;
    },
);
watch(
    () => form.processing,
    (value) => emit('processing', value),
    { immediate: true },
);
function materialLabel(item: RevisionMaterial) {
    const year = item.year === null ? 'год невядомы' : `${item.year} год`;
    const settlement = item.settlement?.name_be ?? 'Населены пункт';
    const parish = item.settlement?.parish?.name_be ?? 'Парафія не пазначаная';
    return `${parish} — ${settlement} — ${year}`;
}
function submissionTarget() {
    if (revisionMode.value && props.material) {
        return {
            location: {
                kind: 'revision' as const,
                originalParentId: props.material.id,
                targetParentId: Number(form.revision_material_id),
                recordId: props.record?.id ?? null,
            },
            endpoint: props.record
                ? updateHousehold({
                      material: props.material.id,
                      record: props.record.id,
                  })
                : storeHousehold(Number(form.revision_material_id)),
        };
    }
    if (!props.book) return null;
    return {
        location: {
            kind: 'metric' as const,
            originalParentId: props.book.id,
            targetParentId: Number(form.metric_book_id),
            recordId: props.record?.id ?? null,
        },
        endpoint: props.record
            ? updateMetric({ book: props.book.id, record: props.record.id })
            : storeMetric(Number(form.metric_book_id)),
    };
}
function submit(event: Event) {
    if (uncertain.value || form.processing) {
        return;
    }
    const continueAfterSave =
        !props.record &&
        (event as SubmitEvent).submitter?.getAttribute('value') === 'continue';
    form.transform(({ dates, household_number, ...data }) =>
        revisionMode.value
            ? {
                  ...data,
                  household_number,
                  save_and_continue: continueAfterSave,
              }
            : {
                  ...data,
                  dates,
                  save_and_continue: continueAfterSave,
              },
    );
    const target = submissionTarget();
    if (!target) return;
    submittedLocation.value = Object.freeze(target.location);
    form.submit(target.endpoint, {
        preserveScroll: true,
        preserveState: true,
        onSuccess: async (page) => {
            if (!continueAfterSave) {
                emit('saved');
                return;
            }
            const nextRecord = page.flash.nextArchiveRecord as
                | NextRecord
                | undefined;
            if (!nextRecord) {
                form.setError(
                    'citation',
                    'Не атрыманы звесткі для наступнага запісу. Праверце захаваны стан.',
                );
                return;
            }
            form.metric_book_id = nextRecord.metric_book_id ?? '';
            form.revision_material_id = nextRecord.revision_material_id ?? '';
            form.record_kind = nextRecord.record_kind;
            await nextTick();
            form.dates = nextRecord.dates.map((date) => ({ ...date }));
            form.citation = nextRecord.citation ?? '';
            form.household_number = '';
            form.texts = { transcription: '', translation: '' };
            form.note = '';
            form.confirm_duplicate = false;
            form.clearErrors();
            form.defaults();
            await nextTick();
            formElement.value
                ?.querySelector<HTMLTextAreaElement>('#text-transcription')
                ?.focus();
        },
        onNetworkError: () => {
            uncertain.value = true;
            return false;
        },
    });
}
const variants = {
    transcription: 'Транскрыпцыя',
    translation: 'Пераклад',
} as const;
</script>
<template>
    <form
        ref="formElement"
        class="flex min-h-0 flex-col gap-4 overflow-hidden"
        @submit.prevent="submit"
    >
        <FormFields>
            <div v-if="revisionMode" class="grid gap-2">
                <Label for="record-material"
                    >Рэвізская казка
                    <span class="text-primary" aria-hidden="true"
                        >*</span
                    ></Label
                ><select
                    id="record-material"
                    v-model="form.revision_material_id"
                    required
                    class="h-9 w-full min-w-0 rounded-md border bg-background px-3 text-sm"
                >
                    <option
                        v-for="item in materials"
                        :key="item.id"
                        :value="item.id"
                    >
                        {{ materialLabel(item) }}
                    </option>
                </select>
            </div>
            <div v-else class="grid gap-2">
                <Label for="record-book"
                    >Кніга
                    <span class="text-primary" aria-hidden="true"
                        >*</span
                    ></Label
                ><select
                    id="record-book"
                    v-model="form.metric_book_id"
                    required
                    class="h-9 w-full min-w-0 rounded-md border bg-background px-3 text-sm"
                >
                    <option
                        v-for="item in books"
                        :key="item.id"
                        :value="item.id"
                    >
                        {{ item.parish?.name_be ?? 'Парафія' }}
                        — {{ item.year }} (кніга № {{ item.id }})
                    </option>
                </select>
            </div>
            <div v-if="revisionMode" class="grid gap-2">
                <Label for="household-number">Нумар двара</Label>
                <Input
                    id="household-number"
                    v-model="form.household_number"
                    maxlength="255"
                />
            </div>
            <div v-if="!revisionMode" class="grid gap-2">
                <Label for="record-kind"
                    >Тып акта
                    <span class="text-primary" aria-hidden="true"
                        >*</span
                    ></Label
                ><select
                    id="record-kind"
                    required
                    v-model="form.record_kind"
                    class="h-9 w-full min-w-0 rounded-md border bg-background px-3 text-sm"
                >
                    <option value="" disabled>Выберыце тып акта</option>
                    <option
                        v-for="(label, kind) in metricRecordKinds"
                        :key="kind"
                        :value="kind"
                    >
                        {{ label }}
                    </option>
                </select>
            </div>
            <fieldset class="grid gap-5">
                <legend class="mb-3 text-sm leading-none font-medium">
                    Тэкст <span class="text-primary" aria-hidden="true">*</span>
                </legend>
                <div
                    v-for="(label, key) in variants"
                    :key="key"
                    class="grid gap-2"
                >
                    <Label :for="`text-${key}`">{{ label }}</Label
                    ><textarea
                        :id="`text-${key}`"
                        v-model="form.texts[key]"
                        :required="
                            !Object.entries(form.texts).some(
                                ([variant, text]) =>
                                    variant !== key && text.trim(),
                            )
                        "
                        rows="8"
                        class="w-full rounded-md border bg-background p-3 font-mono"
                        spellcheck="false"
                    />
                </div>
            </fieldset>
            <fieldset v-if="!revisionMode" class="grid gap-3">
                <legend class="mb-3 text-sm leading-none font-medium">
                    Даты
                </legend>
                <div
                    v-for="(date, index) in form.dates"
                    :key="index"
                    class="grid grid-cols-[repeat(3,minmax(0,1fr))_2.25rem] items-center gap-2 sm:grid-cols-[minmax(0,1.6fr)_repeat(3,minmax(0,1fr))_2.25rem]"
                >
                    <select
                        :id="`event-${index}`"
                        v-model="date.event"
                        :aria-label="`Падзея ${index + 1}`"
                        class="col-span-3 h-9 min-w-0 rounded-md border bg-background px-3 text-sm sm:col-span-1"
                    >
                        <option
                            v-for="(label, event) in dateEvents"
                            :key="event"
                            :value="event"
                        >
                            {{ label }}
                        </option>
                    </select>
                    <div
                        class="col-span-4 grid grid-cols-[1.25fr_1fr_1fr] gap-2 sm:contents"
                    >
                        <Input
                            :id="`year-${index}`"
                            :aria-label="`Год падзеі ${index + 1}`"
                            placeholder="Год"
                            class="px-2 sm:col-start-2 sm:row-start-1"
                            :model-value="date.year ?? ''"
                            @update:model-value="
                                date.year =
                                    $event === '' ? null : Number($event)
                            "
                            type="number"
                            min="1"
                            max="9999"
                        />
                        <Input
                            :id="`month-${index}`"
                            :aria-label="`Месяц падзеі ${index + 1}`"
                            placeholder="Месяц"
                            class="px-2 sm:col-start-3 sm:row-start-1"
                            :model-value="date.month ?? ''"
                            @update:model-value="
                                date.month =
                                    $event === '' ? null : Number($event)
                            "
                            type="number"
                            min="1"
                            max="12"
                        />
                        <Input
                            :id="`day-${index}`"
                            :aria-label="`Дзень падзеі ${index + 1}`"
                            placeholder="Дзень"
                            class="px-2 sm:col-start-4 sm:row-start-1"
                            :model-value="date.day ?? ''"
                            @update:model-value="
                                date.day = $event === '' ? null : Number($event)
                            "
                            type="number"
                            min="1"
                            max="31"
                        />
                    </div>
                    <Button
                        type="button"
                        variant="outline"
                        size="icon"
                        class="col-start-4 row-start-1 sm:col-start-5"
                        :aria-label="`Прыбраць дату ${index + 1}`"
                        @click="form.dates.splice(index, 1)"
                        ><X class="size-4" aria-hidden="true"
                    /></Button>
                </div>
                <Button
                    class="w-fit"
                    type="button"
                    variant="outline"
                    @click="
                        form.dates.push({
                            event: defaultDateEvent(form.record_kind),
                            year: null,
                            month: null,
                            day: null,
                        })
                    "
                    >Дадаць дату</Button
                >
            </fieldset>
            <div class="grid gap-2">
                <Label for="citation">Архіўная спасылка</Label
                ><Input id="citation" v-model="form.citation" />
            </div>
            <div class="grid gap-2">
                <Label for="record-note">Заўвага</Label
                ><textarea
                    id="record-note"
                    v-model="form.note"
                    rows="3"
                    class="rounded-md border bg-background p-3"
                />
            </div>
            <div
                v-if="form.hasErrors"
                role="alert"
                class="grid gap-2 rounded-md border border-destructive p-3"
            >
                <p v-for="(error, key) in errors" :key="key">
                    <a
                        v-if="
                            key === 'duplicate' &&
                            /^https?:\/\/|^\//.test(error)
                        "
                        :href="error"
                        target="_blank"
                        rel="noopener"
                        class="underline"
                        >Такі тэкст ужо ёсць: адкрыць існы запіс у новай
                        укладцы</a
                    ><template v-else>{{ error }}</template>
                </p>
                <label v-if="errors.duplicate" class="flex items-center gap-2"
                    ><input
                        v-model="form.confirm_duplicate"
                        type="checkbox"
                    />Пацвярджаю захаванне паўтору.</label
                >
            </div>
            <p v-if="errors.general && currentRecordUrl" class="text-sm">
                <a
                    :href="currentRecordUrl"
                    target="_blank"
                    rel="noopener"
                    class="underline"
                    >Прачытаць актуальны стан у новай укладцы</a
                >. Увод гэтай формы захаваны.
            </p>
            <div
                v-if="uncertain"
                role="alert"
                class="grid gap-2 rounded-md border p-3"
            >
                <p>
                    Вынік не пацверджаны праз сеткавы збой. Захаванне магло
                    завяршыцца. Спачатку перачытайце захаваны стан перад
                    паўторам; уведзены тэкст застаўся тут.
                </p>
                <a
                    v-for="link in recoveryLinks"
                    :key="link.url"
                    :href="link.url"
                    target="_blank"
                    rel="noopener"
                    class="underline"
                    >{{ link.label }} (у новай укладцы)</a
                ><Button
                    class="w-fit"
                    type="button"
                    variant="outline"
                    @click="uncertain = false"
                    >Захаваны стан перачытаны</Button
                >
            </div>
            <p v-if="form.recentlySuccessful" role="status">
                {{ revisionMode ? 'Двор захаваны.' : 'Акт захаваны.' }}
            </p>
        </FormFields>
        <FormActions :processing="form.processing">
            <template v-if="!record" #secondary>
                <Button
                    type="submit"
                    value="continue"
                    variant="outline"
                    :disabled="form.processing || uncertain"
                    >Захаваць і дадаць наступны</Button
                >
            </template>
            <Button :disabled="form.processing || uncertain">{{
                form.processing
                    ? 'Захаванне…'
                    : revisionMode
                      ? 'Захаваць двор'
                      : 'Захаваць акт'
            }}</Button>
        </FormActions>
    </form>
</template>
