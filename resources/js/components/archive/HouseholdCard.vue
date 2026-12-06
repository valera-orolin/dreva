<script setup lang="ts">
import { Link } from '@inertiajs/vue3';
import { show } from '@/routes/archive/households';
import type { ArchiveRecord } from '@/types/archive';

defineProps<{
    record: ArchiveRecord;
    materialId: number;
    materialYear?: number | null;
}>();
</script>

<template>
    <div class="relative hover:bg-[#f3ede3]">
        <Link
            :href="
                show({
                    material: materialId,
                    record: record.id,
                })
            "
            class="grid gap-2 p-5 text-foreground hover:no-underline"
        >
            <div class="text-sm" :class="$slots.actions ? 'pr-8' : undefined">
                <span class="font-semibold text-primary">
                    Двор<span v-if="record.household_number">
                        № {{ record.household_number }}</span
                    >
                </span>
            </div>
            <p class="line-clamp-3 text-sm leading-6 whitespace-pre-wrap">
                {{
                    record.texts.transcription ??
                    record.texts.translation ??
                    'Тэкст не зададзены'
                }}
            </p>
            <div
                v-if="materialYear !== undefined || record.citation?.trim()"
                class="grid grid-cols-2 items-end gap-x-4 gap-y-1 text-sm leading-6 text-muted-foreground"
            >
                <span v-if="materialYear !== undefined">
                    {{
                        materialYear === null
                            ? 'Год невядомы'
                            : `${materialYear} год`
                    }}
                </span>
                <span
                    v-if="record.citation?.trim()"
                    class="col-start-2 text-right whitespace-pre-wrap"
                    >{{ record.citation }}</span
                >
            </div>
        </Link>
        <div v-if="$slots.actions" class="absolute top-5 right-5">
            <slot name="actions" />
        </div>
    </div>
</template>
