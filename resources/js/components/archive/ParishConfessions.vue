<script setup lang="ts">
import { computed } from 'vue';
import { confessionSummary, parishConfessions } from '@/types/archive';
import type { Parish } from '@/types/archive';

const props = defineProps<{ parish: Parish }>();
const periods = computed(() => parishConfessions(props.parish));
</script>

<template>
    <ul v-if="periods.length" class="flex flex-wrap gap-2 text-sm leading-6">
        <li
            v-for="(period, index) in periods"
            :key="index"
            class="rounded-md border bg-[#fcf9f3] px-3 py-1 group-hover:bg-[#ead9d8]"
        >
            {{ period.confession
            }}<span v-if="period.from_year" class="text-muted-foreground">
                з {{ period.from_year }} г.</span
            >
        </li>
    </ul>
    <p v-else class="text-sm leading-6">{{ confessionSummary(parish) }}</p>
</template>
