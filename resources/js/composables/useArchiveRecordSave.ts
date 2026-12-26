import { useForm } from '@inertiajs/vue3';
import { computed, nextTick, ref, shallowRef, watch } from 'vue';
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
import type { ArchiveRecord, RecordKind } from '@/types/archive';

export type ArchiveRecordSource = 'metric' | 'revision';

type SaveContext = {
    source: ArchiveRecordSource;
    parentId: number;
    record?: ArchiveRecord | null;
};

type NextRecord = Pick<
    ArchiveRecord,
    | 'metric_book_id'
    | 'revision_material_id'
    | 'record_kind'
    | 'dates'
    | 'citation'
>;

type SubmittedLocation = Readonly<{
    source: ArchiveRecordSource;
    originalParentId: number;
    targetParentId: number;
    recordId: number | null;
}>;

const sourceRoutes = {
    metric: {
        parentField: 'metric_book_id',
        store: storeMetric,
        update: (bookId: number, recordId: number) =>
            updateMetric({ book: bookId, record: recordId }),
        parentUrl: showBook.url,
        recordUrl: (bookId: number, recordId: number) =>
            showMetric.url({ book: bookId, record: recordId }),
        submittedLabel: 'Адкрыць кнігу, у якую адпраўлены акт',
        originalLabel: 'Праверыць акт у папярэдняй кнізе',
        targetLabel: 'Праверыць акт у выбранай кнізе',
    },
    revision: {
        parentField: 'revision_material_id',
        store: storeHousehold,
        update: (materialId: number, recordId: number) =>
            updateHousehold({ material: materialId, record: recordId }),
        parentUrl: showMaterial.url,
        recordUrl: (materialId: number, recordId: number) =>
            showHousehold.url({ material: materialId, record: recordId }),
        submittedLabel: 'Адкрыць рэвізскую казку, у якую адпраўлены двор',
        originalLabel: 'Праверыць двор ў папярэдняй рэвізскай казцы',
        targetLabel: 'Праверыць двор ў выбранай рэвізскай казцы',
    },
} as const;

export function buildRecoveryLinks(submitted: SubmittedLocation | null) {
    if (!submitted) return [];

    const routes = sourceRoutes[submitted.source];
    if (submitted.recordId === null) {
        return [
            {
                url: routes.parentUrl(submitted.targetParentId),
                label: routes.submittedLabel,
            },
        ];
    }

    const links: { url: string; label: string }[] = [
        {
            url: routes.recordUrl(
                submitted.originalParentId,
                submitted.recordId,
            ),
            label: routes.originalLabel,
        },
    ];
    if (submitted.targetParentId !== submitted.originalParentId) {
        links.push({
            url: routes.recordUrl(submitted.targetParentId, submitted.recordId),
            label: routes.targetLabel,
        });
    }
    return links;
}

export function useArchiveRecordSave(
    context: SaveContext,
    callbacks: { saved: () => void; readyForNext: () => void },
) {
    const record = context.record;
    const form = useForm({
        metric_book_id:
            record?.metric_book_id ??
            (context.source === 'metric' ? context.parentId : ''),
        revision_material_id:
            record?.revision_material_id ??
            (context.source === 'revision' ? context.parentId : ''),
        record_kind:
            record?.record_kind ??
            (context.source === 'revision'
                ? ('RevisionHousehold' as RecordKind)
                : ''),
        household_number: record?.household_number ?? '',
        texts: {
            transcription: record?.texts.transcription ?? '',
            translation: record?.texts.translation ?? '',
        },
        dates: (record?.dates ?? []).map((date) => ({ ...date })),
        citation: record?.citation ?? '',
        note: record?.note ?? '',
        confirm_duplicate: false,
    });
    const saveOutcomeUncertain = ref(false);
    const submittedLocation = shallowRef<SubmittedLocation | null>(null);
    const recoveryLinks = computed(() =>
        buildRecoveryLinks(submittedLocation.value),
    );
    const currentRecordUrl = computed(() =>
        context.record
            ? sourceRoutes[context.source].recordUrl(
                  context.parentId,
                  context.record.id,
              )
            : null,
    );

    watch(
        () => [form.texts.transcription, form.texts.translation],
        () => {
            form.confirm_duplicate = false;
        },
    );

    async function prepareNextRecord(nextRecord?: NextRecord) {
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
        callbacks.readyForNext();
    }

    function submitRecordSave(continueRequested: boolean) {
        if (saveOutcomeUncertain.value || form.processing) return;

        const { source, parentId, record } = context;
        const routes = sourceRoutes[source];
        const recordId = record?.id ?? null;
        const targetParentId = Number(form[routes.parentField]);
        const continueAfterSave = recordId === null && continueRequested;
        const endpoint =
            recordId === null
                ? routes.store(targetParentId)
                : routes.update(parentId, recordId);

        form.transform((data) => ({
            [routes.parentField]: data[routes.parentField],
            record_kind: data.record_kind,
            texts: data.texts,
            citation: data.citation,
            note: data.note,
            confirm_duplicate: data.confirm_duplicate,
            save_and_continue: continueAfterSave,
            ...(source === 'revision'
                ? { household_number: data.household_number }
                : { dates: data.dates }),
        }));
        submittedLocation.value = {
            source,
            originalParentId: parentId,
            targetParentId,
            recordId,
        };

        form.submit(endpoint, {
            preserveScroll: true,
            preserveState: true,
            onSuccess: (page) => {
                if (continueAfterSave) {
                    return prepareNextRecord(
                        page.flash.nextArchiveRecord as NextRecord | undefined,
                    );
                }
                callbacks.saved();
            },
            onNetworkError: () => {
                saveOutcomeUncertain.value = true;
                return false;
            },
        });
    }

    return {
        form,
        submitRecordSave,
        saveOutcomeUncertain,
        recoveryLinks,
        currentRecordUrl,
    };
}
