<script setup lang="ts">
import { Link } from '@inertiajs/vue3';
import DrevaBrand from '@/components/DrevaBrand.vue';
import { home } from '@/routes';

defineProps<{
    title?: string;
    description?: string;
}>();
</script>

<template>
    <div
        lang="be"
        class="auth-shell flex min-h-svh flex-col bg-[#f3ede3] text-[#342b29]"
    >
        <header class="px-6 py-3 sm:px-10 lg:px-16">
            <Link
                :href="home()"
                aria-label="Дрэва — галоўная старонка"
                class="inline-flex items-center gap-3 rounded-sm focus-visible:outline-2 focus-visible:outline-offset-4 focus-visible:outline-primary"
            >
                <DrevaBrand />
            </Link>
        </header>

        <main
            class="mx-auto grid w-full max-w-6xl flex-1 items-center gap-8 px-6 py-3 sm:px-10 lg:grid-cols-[1fr_440px] lg:gap-20"
        >
            <section class="hidden lg:block" aria-labelledby="poem-title">
                <h2
                    id="poem-title"
                    class="font-serif text-3xl font-normal text-primary"
                >
                    Продкі
                </h2>
                <p class="mt-1 text-sm text-muted-foreground">
                    Алесь Пісьмянкоў
                </p>
                <blockquote
                    class="auth-poem mt-4 space-y-3 font-serif text-base leading-6"
                >
                    <p>
                        Калі марнею ад нягод<br />
                        I сэрцу цесна,<br />
                        Я ўспамінаю радавод<br />
                        I продкаў песьні.
                    </p>
                    <p>
                        Яны ідуць за годам год<br />
                        Зь мячом і з плугам.<br />
                        О, мой нязводны род,<br />
                        Ён моцны духам!
                    </p>
                    <p>
                        Імёны памяць берагла,<br />
                        Вяла празь церні,<br />
                        Каб я ня сеяў зла,<br />
                        А толькі – зерне.
                    </p>
                    <p>
                        Да іх іду я зноў і зноў,<br />
                        Ім веру сьвята.<br />
                        Таму й вяду сваіх сыноў<br />
                        Да іх на раду.
                    </p>
                </blockquote>
            </section>

            <section
                class="mx-auto w-full max-w-md rounded-xl border border-border bg-[#fcf9f3] p-6 shadow-sm"
                aria-labelledby="auth-title"
            >
                <div class="mb-5 space-y-2">
                    <h1
                        id="auth-title"
                        class="font-serif text-3xl leading-tight font-normal"
                    >
                        {{ title }}
                    </h1>
                    <p class="text-sm leading-6 text-muted-foreground">
                        {{ description }}
                    </p>
                </div>
                <slot />
            </section>
        </main>

        <footer
            class="px-6 py-2 text-center text-xs text-muted-foreground sm:px-10 lg:text-left"
        >
            Дрэва · Асабісты даследчы архіў
        </footer>
    </div>
</template>

<style scoped>
.auth-shell {
    --background: #fcf9f3;
    --foreground: #342b29;
    --primary: #792c3d;
    --primary-foreground: #fffaf6;
    --muted: #eae2d6;
    --muted-foreground: #71635c;
    --border: #d8ccbe;
    --input: #d8ccbe;
    --ring: #792c3d;
    --secondary: #eae2d6;
    --secondary-foreground: #342b29;
    --accent: #ead9d8;
    --accent-foreground: #792c3d;
    --destructive: #9d263c;
    color-scheme: light;
    overflow-wrap: anywhere;
}

@media (min-width: 1024px) and (max-height: 700px) {
    .auth-poem {
        line-height: 1.25rem;
    }
}
</style>
