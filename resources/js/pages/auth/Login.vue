<script setup lang="ts">
import { Form, Head } from '@inertiajs/vue3';
import InputError from '@/components/InputError.vue';
import PasswordInput from '@/components/PasswordInput.vue';
import { Button } from '@/components/ui/button';
import { Checkbox } from '@/components/ui/checkbox';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import { Spinner } from '@/components/ui/spinner';
import { store } from '@/routes/login';

defineOptions({
    layout: {
        title: 'Уваход у архіў',
        description: 'Увайдзіце ў свой акаўнт, каб працягнуць даследаванне.',
    },
});

defineProps<{
    status?: string;
}>();
</script>

<template>
    <div>
        <Head title="Уваход — Дрэва" />

        <div
            v-if="status"
            role="status"
            class="mb-6 rounded-md border border-border bg-muted p-3 text-sm text-foreground"
        >
            {{ status }}
        </div>

        <Form
            v-bind="store.form()"
            :reset-on-success="['password']"
            v-slot="{ errors, processing }"
            class="flex flex-col gap-6"
        >
            <div class="grid gap-2">
                <Label for="email">Электронная пошта</Label>
                <Input
                    id="email"
                    type="email"
                    name="email"
                    required
                    v-focus
                    autocomplete="email"
                    placeholder="name@example.com"
                    class="h-11"
                    :aria-invalid="Boolean(errors.email)"
                    :aria-describedby="errors.email ? 'email-error' : undefined"
                />
                <InputError id="email-error" :message="errors.email" />
            </div>

            <div class="grid gap-2">
                <Label for="password">Пароль</Label>
                <PasswordInput
                    id="password"
                    name="password"
                    required
                    :autofocus="false"
                    autocomplete="current-password"
                    placeholder="Ваш пароль"
                    class="h-11"
                    show-password-label="Паказаць пароль"
                    hide-password-label="Схаваць пароль"
                    :aria-invalid="Boolean(errors.password)"
                    :aria-describedby="
                        errors.password ? 'password-error' : undefined
                    "
                />
                <InputError id="password-error" :message="errors.password" />
            </div>

            <div
                class="flex flex-wrap items-center justify-between gap-4 text-sm"
            >
                <Label
                    for="remember"
                    class="flex items-center gap-2 font-normal"
                >
                    <Checkbox id="remember" name="remember" />
                    <span>Запомніць мяне</span>
                </Label>
            </div>

            <Button
                type="submit"
                class="h-11 w-full"
                :disabled="processing"
                :aria-busy="processing"
                data-test="login-button"
            >
                <Spinner v-if="processing" aria-hidden="true" />
                {{ processing ? 'Уваход…' : 'Увайсці ў архіў' }}
            </Button>
        </Form>
    </div>
</template>
