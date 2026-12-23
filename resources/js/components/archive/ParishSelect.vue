<script setup lang="ts">
import { Check, ChevronDown, X } from '@lucide/vue';
import {
    ComboboxAnchor,
    ComboboxContent,
    ComboboxEmpty,
    ComboboxInput,
    ComboboxItem,
    ComboboxItemIndicator,
    ComboboxPortal,
    ComboboxRoot,
    ComboboxTrigger,
    ComboboxViewport,
} from 'reka-ui';
import type { AcceptableValue } from 'reka-ui';
import { computed, ref, watchEffect } from 'vue';
import type { Parish } from '@/types/archive';

const props = withDefaults(
    defineProps<{
        id: string;
        parishes: Parish[];
        multiple?: boolean;
        required?: boolean;
        disabled?: boolean;
        invalid?: boolean;
    }>(),
    {
        multiple: true,
        required: false,
        disabled: false,
        invalid: false,
    },
);
const model = defineModel<number[]>({ required: true });
const open = ref(false);
const control = ref<HTMLElement | null>(null);
const selectedParishes = computed(() =>
    model.value
        .map((id) => props.parishes.find((parish) => parish.id === id))
        .filter((parish): parish is Parish => parish !== undefined),
);

watchEffect(
    () => {
        const message =
            props.required && model.value.length === 0
                ? 'Выберыце парафію са спіса.'
                : '';
        control.value
            ?.querySelector<HTMLInputElement>('input')
            ?.setCustomValidity(message);
    },
    { flush: 'post' },
);

function updateSelection(value: AcceptableValue | AcceptableValue[]) {
    if (props.disabled) return;
    const ids = (Array.isArray(value) ? value : [value]).filter(
        (id): id is number => typeof id === 'number',
    );
    model.value = props.multiple ? ids : ids.slice(-1);
    if (!props.multiple) open.value = false;
}

function removeParish(id: number) {
    if (props.disabled) return;
    model.value = model.value.filter((selectedId) => selectedId !== id);
}
</script>

<template>
    <div ref="control" class="min-w-0">
        <ComboboxRoot
            v-model:open="open"
            :model-value="multiple ? model : model[0]"
            :disabled="disabled"
            :multiple="multiple"
            open-on-focus
            open-on-click
            @update:model-value="updateSelection"
        >
            <ComboboxAnchor as-child>
                <div
                    class="flex min-h-10 flex-wrap items-center gap-1.5 rounded-md border bg-background p-1.5 focus-within:border-ring focus-within:ring-2 focus-within:ring-ring/50"
                    :class="invalid ? 'border-destructive' : undefined"
                >
                    <span
                        v-for="parish in selectedParishes"
                        :key="parish.id"
                        class="inline-flex max-w-full items-center gap-1 rounded border bg-secondary px-2 py-1 text-sm"
                    >
                        <span class="min-w-0 break-words">{{
                            parish.name_be
                        }}</span>
                        <button
                            type="button"
                            class="shrink-0 cursor-pointer rounded p-0.5 text-muted-foreground hover:bg-accent hover:text-primary disabled:cursor-default disabled:opacity-50"
                            :disabled="disabled"
                            :aria-label="`Прыбраць парафію ${parish.name_be}`"
                            @pointerdown.prevent
                            @click.stop="removeParish(parish.id)"
                        >
                            <X class="size-3.5" aria-hidden="true" />
                        </button>
                    </span>
                    <ComboboxInput
                        :id="id"
                        :display-value="() => ''"
                        :disabled="disabled"
                        :aria-label="multiple ? 'Парафіі' : 'Парафія'"
                        :aria-required="required || undefined"
                        :aria-invalid="invalid || undefined"
                        autocomplete="off"
                        placeholder="Знайсці парафію…"
                        class="min-w-24 flex-1 border-0 bg-transparent px-1 py-1 text-sm outline-none focus-visible:outline-none"
                    />
                    <ComboboxTrigger
                        class="ml-auto shrink-0 cursor-pointer rounded p-1.5 text-muted-foreground hover:bg-accent disabled:cursor-default disabled:opacity-50"
                        :disabled="disabled"
                        aria-label="Паказаць парафіі"
                    >
                        <ChevronDown class="size-4" aria-hidden="true" />
                    </ComboboxTrigger>
                </div>
            </ComboboxAnchor>
            <ComboboxPortal>
                <ComboboxContent
                    position="popper"
                    align="start"
                    :side-offset="4"
                    :collision-padding="12"
                    class="archive-shell z-[60] w-(--reka-combobox-trigger-width) max-w-[calc(100vw-2rem)] overflow-hidden rounded-md border bg-background shadow-md"
                >
                    <ComboboxViewport
                        class="archive-dialog-scroll max-h-[min(15rem,var(--reka-combobox-content-available-height))] overflow-y-auto p-1"
                    >
                        <ComboboxEmpty
                            class="p-3 text-sm text-muted-foreground"
                        >
                            {{
                                parishes.length
                                    ? 'Парафіі не знойдзены.'
                                    : 'Парафій пакуль няма.'
                            }}
                        </ComboboxEmpty>
                        <ComboboxItem
                            v-for="parish in parishes"
                            :key="parish.id"
                            :value="parish.id"
                            :text-value="
                                [
                                    parish.name_be,
                                    ...(parish.alternative_names ?? []).map(
                                        (name) => name.name,
                                    ),
                                ].join(' ')
                            "
                            class="relative cursor-pointer rounded py-2 pr-3 pl-8 text-sm outline-none data-highlighted:bg-accent data-highlighted:text-primary"
                        >
                            <ComboboxItemIndicator
                                class="absolute top-2.5 left-2"
                                ><Check class="size-4" aria-hidden="true"
                            /></ComboboxItemIndicator>
                            {{ parish.name_be }}
                        </ComboboxItem>
                    </ComboboxViewport>
                </ComboboxContent>
            </ComboboxPortal>
        </ComboboxRoot>
    </div>
</template>
