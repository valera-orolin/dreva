<script setup lang="ts">
import { Button } from '@/components/ui/button';

withDefaults(defineProps<{ processing: boolean; searchLabel?: string }>(), {
    searchLabel: 'Знайсці',
});
const emit = defineEmits<{ reset: [] }>();
</script>

<template>
    <div class="flex w-full gap-2 *:flex-1 sm:w-auto sm:*:flex-none">
        <Button type="submit" :disabled="processing">{{ searchLabel }}</Button>
        <Button
            type="button"
            variant="outline"
            :disabled="processing"
            @click="emit('reset')"
            >Скінуць пошук</Button
        >
    </div>
</template>
