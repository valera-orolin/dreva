<script setup lang="ts">
import { ref } from 'vue';
import { Pencil, X } from '@lucide/vue';
import { Button } from '@/components/ui/button';
import {
    Dialog,
    DialogClose,
    DialogContent,
    DialogHeader,
    DialogTitle,
    DialogTrigger,
} from '@/components/ui/dialog';
const props = withDefaults(
    defineProps<{
        title: string;
        loading?: boolean;
        loadError?: boolean;
        resetOnClose?: boolean;
        variant?: 'default' | 'outline' | 'ghost';
        iconOnly?: boolean;
    }>(),
    { variant: 'default', resetOnClose: true },
);
const emit = defineEmits<{ open: [] }>();
const open = ref(false);
const activated = ref(false);
const processing = ref(false);
function setOpen(value: boolean) {
    if (processing.value) return;
    open.value = value;
    if (value) {
        activated.value = true;
        emit('open');
    } else if (props.resetOnClose) {
        activated.value = false;
    }
}
function setProcessing(value: boolean) {
    processing.value = value;
}
function closeAfterSave() {
    processing.value = false;
    setOpen(false);
}
</script>
<template>
    <Dialog :open="open" :unmount-on-hide="false" @update:open="setOpen">
        <DialogTrigger as-child>
            <Button
                type="button"
                :variant="variant"
                :disabled="processing"
                :size="iconOnly ? 'icon-sm' : 'default'"
                :class="
                    iconOnly
                        ? 'size-5! min-h-5! p-0 text-primary hover:text-primary'
                        : undefined
                "
                :aria-label="iconOnly ? title : undefined"
                :title="iconOnly ? title : undefined"
            >
                <Pencil v-if="iconOnly" class="size-4" aria-hidden="true" />
                <template v-else>{{ title }}</template>
            </Button>
        </DialogTrigger>
        <DialogContent
            v-if="activated"
            :show-close-button="false"
            :aria-describedby="undefined"
            class="archive-shell max-h-[calc(100svh-2rem)] overflow-hidden p-1.5 sm:max-w-2xl [&>*]:min-w-0"
            @escape-key-down="
                (event) => {
                    if (processing) event.preventDefault();
                }
            "
            @interact-outside="
                (event) => {
                    if (processing) event.preventDefault();
                }
            "
        >
            <div
                class="flex max-h-[calc(100svh-3rem)] min-h-0 flex-col gap-4 overflow-hidden rounded-md p-[18px]"
            >
                <DialogHeader class="shrink-0">
                    <div class="flex items-start justify-between gap-2">
                        <DialogTitle
                            class="text-left font-serif text-2xl font-normal"
                            >{{ title }}</DialogTitle
                        >
                        <DialogClose as-child>
                            <Button
                                type="button"
                                variant="ghost"
                                :disabled="processing"
                                ><X
                                    class="size-4 sm:hidden"
                                    aria-hidden="true"
                                /><span class="sr-only sm:not-sr-only"
                                    >Закрыць</span
                                ></Button
                            >
                        </DialogClose>
                    </div>
                </DialogHeader>
                <p v-if="loading" role="status" class="animate-pulse">
                    Загрузка варыянтаў…
                </p>
                <div v-if="loading" class="grid gap-2">
                    <p v-if="loadError" role="alert">
                        Не ўдалося загрузіць варыянты. Праверце злучэнне і
                        паўтарыце.
                    </p>
                    <Button
                        type="button"
                        variant="outline"
                        @click="emit('open')"
                        >Паўтарыць загрузку</Button
                    >
                </div>
                <slot
                    v-else
                    :set-processing="setProcessing"
                    :close-after-save="closeAfterSave"
                />
            </div>
        </DialogContent>
    </Dialog>
</template>
