<script setup lang="ts">
import { Head, Link, router, useForm } from '@inertiajs/vue3';
import { ref } from 'vue';
import Heading from '@/components/archive/ArchiveHeading.vue';
import EditPanel from '@/components/archive/EditPanel.vue';
import SurnameForm from '@/components/archive/SurnameForm.vue';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { index, show } from '@/routes/archive/surnames';
import type { Paginated, Parish, Surname } from '@/types/archive';
const props = defineProps<{
    surnames: Paginated<Surname>;
    search: string;
    parishes?: Parish[];
}>();
const searchForm = useForm({ q: props.search });
const searchFailed = ref(false);
const loading = ref(false);
const loadError = ref(false);
function loadParishes() {
    loading.value = true;
    loadError.value = false;
    router.reload({
        only: ['parishes'],
        onSuccess: () => {
            loading.value = false;
        },
        onNetworkError: () => {
            loadError.value = true;
            return false;
        },
        onHttpException: () => {
            loadError.value = true;
            return false;
        },
    });
}
function search() {
    searchForm.get(index.url(), {
        preserveState: true,
        onSuccess: () => {
            searchFailed.value = false;
        },
        onNetworkError: () => {
            searchFailed.value = true;
            return false;
        },
    });
}
</script>
<template>
    <div class="archive-page grid gap-6">
        <Head title="Усе прозвішчы" />
        <Heading
            title="Усе прозвішчы"
            description="Адзін запіс можа належаць некалькім парафіям."
        >
            <EditPanel
                title="Дадаць прозвішча"
                :loading="loading"
                :load-error="loadError"
                @open="loadParishes"
                v-slot="{ setProcessing, closeAfterSave }"
                ><SurnameForm
                    :parishes="parishes"
                    @processing="setProcessing"
                    @saved="closeAfterSave"
            /></EditPanel>
        </Heading>
        <form class="grid gap-2" @submit.prevent="search">
            <label for="surname-search"
                >Пошук па ўсіх асноўных і дадатковых напісаннях</label
            >
            <div class="flex flex-wrap gap-2">
                <Input
                    id="surname-search"
                    v-model="searchForm.q"
                    type="search"
                    maxlength="200"
                    class="sm:flex-1"
                /><Button :disabled="searchForm.processing">Знайсці</Button
                ><Button
                    type="button"
                    variant="outline"
                    @click="
                        searchForm.q = '';
                        search();
                    "
                    >Скінуць пошук</Button
                >
            </div>
            <p v-if="searchForm.errors.q" role="alert">
                {{ searchForm.errors.q }}
            </p>
        </form>
        <p v-if="searchForm.processing" role="status">Пошук…</p>
        <p v-if="searchFailed" role="alert">
            Не ўдалося атрымаць вынікі. Паўтарыце пошук.
        </p>
        <p>Знойдзена прозвішчаў: {{ surnames.total }}</p>
        <p v-if="!surnames.data.length" class="archive-paper p-6">
            {{
                props.search
                    ? 'Нічога не знойдзена. Змяніце запыт.'
                    : 'Слоўнік пакуль пусты. Дадайце прозвішча.'
            }}
        </p>
        <ul v-else class="archive-paper divide-y">
            <li v-for="surname in surnames.data" :key="surname.id">
                <Link
                    :href="show(surname.id)"
                    class="block p-5 font-serif text-xl"
                    >{{
                        surname.name_be || surname.name_ru || surname.name_pl
                    }}</Link
                >
            </li>
        </ul>
        <nav
            aria-label="Старонкі слоўніка"
            class="flex flex-wrap items-center gap-3"
        >
            <Link
                v-if="surnames.prev_page_url"
                :href="surnames.prev_page_url"
                class="archive-button"
                >← Папярэдняя</Link
            ><span>{{ surnames.current_page }} / {{ surnames.last_page }}</span
            ><Link
                v-if="surnames.next_page_url"
                :href="surnames.next_page_url"
                class="archive-button"
                >Наступная →</Link
            >
        </nav>
    </div>
</template>
