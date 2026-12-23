<script setup lang="ts">
import { ref } from 'vue';
import FormActions from '@/components/archive/FormActions.vue';
import { Button } from '@/components/ui/button';
import {
    Tooltip,
    TooltipContent,
    TooltipProvider,
    TooltipTrigger,
} from '@/components/ui/tooltip';
import {
    Dialog,
    DialogContent,
    DialogDescription,
    DialogHeader,
    DialogTitle,
    DialogTrigger,
} from '@/components/ui/dialog';
withDefaults(
    defineProps<{
        title: string;
        description: string;
        processing?: boolean;
        disabledReason?: string;
        uncertain?: boolean;
        errors?: Record<string, string>;
    }>(),
    { processing: false, uncertain: false, errors: () => ({}) },
);
const emit = defineEmits<{ confirm: [] }>();
const open = ref(false);
</script>
<template>
    <Dialog
        :open="open"
        @update:open="
            (value) => {
                if (!processing && !disabledReason) open = value;
            }
        "
    >
        <TooltipProvider v-if="disabledReason" :delay-duration="0">
            <Tooltip>
                <TooltipTrigger as-child>
                    <span
                        tabindex="0"
                        role="group"
                        :aria-label="disabledReason"
                        class="inline-flex w-fit"
                    >
                        <Button variant="destructive" disabled
                            ><slot>Выдаліць</slot></Button
                        >
                    </span>
                </TooltipTrigger>
                <TooltipContent class="max-w-xs bg-[#342b29] text-[#fcf9f3]">{{
                    disabledReason
                }}</TooltipContent>
            </Tooltip>
        </TooltipProvider>
        <DialogTrigger v-else as-child
            ><Button variant="destructive" :disabled="processing"
                ><slot>Выдаліць</slot></Button
            ></DialogTrigger
        >
        <DialogContent
            class="archive-shell [&>*]:min-w-0"
            :show-close-button="false"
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
            <DialogHeader
                ><DialogTitle>{{ title }}</DialogTitle
                ><DialogDescription>{{
                    description
                }}</DialogDescription></DialogHeader
            >
            <p
                v-for="(error, key) in errors"
                :key="key"
                role="alert"
                class="text-destructive"
            >
                {{ error }}
            </p>
            <p v-if="uncertain" role="alert">
                Вынік выдалення не пацверджаны. Перачытайце захаваны стан перад
                паўторам.
            </p>
            <FormActions :processing="processing">
                <Button
                    variant="destructive"
                    :disabled="
                        processing || uncertain || Boolean(disabledReason)
                    "
                    @click="emit('confirm')"
                    >{{ processing ? 'Выдаленне…' : 'Выдаліць' }}</Button
                ></FormActions
            >
        </DialogContent>
    </Dialog>
</template>
