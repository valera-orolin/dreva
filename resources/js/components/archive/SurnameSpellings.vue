<script setup lang="ts">
import { computed } from 'vue';
import type { Surname } from '@/types/archive';

const props = defineProps<{
    surname: Pick<Surname, 'name_be' | 'name_ru' | 'name_pl'>;
}>();
const spellings = computed(() =>
    [
        { language: 'be', name: props.surname.name_be },
        { language: 'ru', name: props.surname.name_ru },
        { language: 'pl', name: props.surname.name_pl },
    ].filter((spelling) => spelling.name),
);
</script>

<template>
    <span class="flex min-w-0 flex-wrap items-baseline gap-x-3 gap-y-1">
        <span
            v-for="(spelling, position) in spellings"
            :key="spelling.language"
            :lang="spelling.language"
            class="[overflow-wrap:anywhere]"
            :class="
                position === 0 ? 'font-serif text-xl' : 'text-sm text-[#71635c]'
            "
            >{{ spelling.name }}</span
        >
    </span>
</template>
