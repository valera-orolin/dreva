<script setup lang="ts">
defineProps<{
    title: string;
    description?: string;
    subtitle?: string;
    eyebrow?: string;
}>();
</script>
<template>
    <header class="grid gap-x-4 gap-y-2 sm:grid-cols-[minmax(0,1fr)_auto]">
        <p v-if="eyebrow" class="archive-eyebrow sm:col-span-2">
            {{ eyebrow }}
        </p>
        <h1 class="min-w-0 font-serif text-[32px] leading-tight">
            {{ title }}
        </h1>
        <div
            v-if="$slots.subtitle || subtitle || description"
            class="min-w-0 space-y-2 sm:col-start-1"
        >
            <slot name="subtitle">
                <p v-if="subtitle" class="text-sm text-muted-foreground">
                    {{ subtitle }}
                </p>
            </slot>
            <p v-if="description" class="text-sm text-muted-foreground">
                {{ description }}
            </p>
        </div>
        <div
            v-if="$slots.default"
            class="flex flex-wrap items-center gap-2 sm:col-start-2 sm:mt-px sm:max-w-[min(60vw,42rem)]"
            :class="eyebrow ? 'sm:row-start-2' : 'sm:row-start-1'"
        >
            <slot />
        </div>
    </header>
</template>
