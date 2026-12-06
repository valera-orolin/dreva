<script setup lang="ts">
import { Link } from '@inertiajs/vue3';
import { show } from '@/routes/archive/records';
import { dateEvents, recordTitles } from '@/types/archive';
import type { ArchiveRecord } from '@/types/archive';

defineProps<{
    record: ArchiveRecord;
    bookId: number;
    bookYear?: number;
}>();
</script>

<template>
    <div class="relative hover:bg-[#f3ede3]">
        <Link
            :href="show({ book: bookId, record: record.id })"
            class="grid gap-2 p-5 text-foreground hover:no-underline"
            data-act-card
        >
            <div class="text-sm" :class="$slots.actions ? 'pr-8' : undefined">
                <span class="font-semibold text-primary"
                    >{{ recordTitles[record.record_kind]
                    }}{{
                        record.historical_number
                            ? ` № ${record.historical_number}`
                            : ''
                    }}</span
                >
            </div>
            <p
                class="line-clamp-3 text-sm leading-6 whitespace-pre-wrap"
                data-act-text
            >
                {{ record.texts.translation || 'Пераклад не дададзены.' }}
            </p>
            <div
                class="grid items-end gap-x-4 gap-y-1 text-sm leading-6 text-muted-foreground"
                :class="record.citation?.trim() ? 'grid-cols-2' : 'grid-cols-1'"
            >
                <div class="grid gap-1">
                    <div class="flex flex-wrap gap-x-4 gap-y-1" data-act-dates>
                        <span v-for="(date, index) in record.dates" :key="index"
                            >{{ dateEvents[date.event] }}:
                            {{ date.day ?? '?' }}.{{ date.month ?? '?' }}.{{
                                date.year ?? '?'
                            }}</span
                        >
                        <span v-if="!record.dates.length">Дата невядомая</span>
                    </div>
                    <span v-if="bookYear">Кніга {{ bookYear }}</span>
                </div>
                <span
                    v-if="record.citation?.trim()"
                    class="text-right whitespace-pre-wrap"
                    data-act-citation
                    >{{ record.citation }}</span
                >
            </div>
        </Link>
        <div v-if="$slots.actions" class="absolute top-5 right-5">
            <slot name="actions" />
        </div>
    </div>
</template>
