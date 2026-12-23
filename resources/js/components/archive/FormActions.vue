<script setup lang="ts">
import { Button } from '@/components/ui/button';
import { DialogClose } from '@/components/ui/dialog';

withDefaults(
    defineProps<{
        processing?: boolean;
        showCancel?: boolean;
        cancelLabel?: string;
    }>(),
    {
        processing: false,
        showCancel: true,
        cancelLabel: 'Адмяніць',
    },
);
const emit = defineEmits<{ cancel: [] }>();
</script>

<template>
    <div
        class="archive-form-actions flex shrink-0 flex-col gap-2 border-t pt-4 *:w-full sm:flex-row sm:flex-wrap sm:justify-end sm:*:w-auto [&_[data-slot=button]]:w-full [&_[data-slot=button]]:whitespace-normal sm:[&_[data-slot=button]]:w-auto"
    >
        <DialogClose v-if="showCancel" as-child>
            <Button
                class="order-last sm:order-first"
                type="button"
                variant="outline"
                :disabled="processing"
                @click="emit('cancel')"
                >{{ cancelLabel }}</Button
            >
        </DialogClose>
        <div class="order-first grid min-w-0 sm:order-last"><slot /></div>
        <div v-if="$slots.secondary" class="grid min-w-0">
            <slot name="secondary" />
        </div>
    </div>
</template>
