<script setup lang="ts">
import { Head, Link, useForm } from '@inertiajs/vue3';
import { ref } from 'vue';
import Heading from '@/components/archive/ArchiveHeading.vue';
import EditPanel from '@/components/archive/EditPanel.vue';
import SurnameForm from '@/components/archive/SurnameForm.vue';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import {
    index,
    show,
    attach,
    exportMethod,
} from '@/routes/archive/parish-surnames';
import type { Paginated, Parish, Surname } from '@/types/archive';
const props = defineProps<{
    parish: Parish;
    surnames: Paginated<Surname>;
    search: string;
    dictionarySearch: string;
    dictionary: Paginated<Surname> | null;
}>();
const searchForm = useForm({
    q: props.search,
    dictionary_q: props.dictionarySearch,
});
const attachment = useForm({ surname_id: 0 });
const uncertain = ref(false);
const searchFailed = ref(false);
const attachFailed = ref(false);
const language = ref('be');
function search() {
    searchForm.get(index.url(props.parish.id), {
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
function linkSurname(id: number) {
    attachment.surname_id = id;
    attachment.submit(attach(props.parish.id), {
        preserveScroll: true,
        onNetworkError: () => {
            uncertain.value = true;
            return false;
        },
        onHttpException: () => {
            attachFailed.value = true;
            return false;
        },
    });
}
</script>
<template>
    <div class="archive-page grid gap-6">
        <Head :title="`Прозвішчы — ${parish.name_be}`" />
        <Heading title="Прозвішчы парафіі" :eyebrow="parish.name_be">
            <EditPanel
                title="Стварыць і далучыць прозвішча"
                v-slot="{ setProcessing, closeAfterSave }"
                ><SurnameForm
                    :parish="parish"
                    @processing="setProcessing"
                    @saved="closeAfterSave"
            /></EditPanel>
        </Heading>
        <form class="grid gap-2" @submit.prevent="search">
            <label for="parish-surname-search"
                >Пошук па ўсіх напісаннях у парафіі «{{
                    parish.name_be
                }}»</label
            >
            <div class="flex flex-wrap gap-2">
                <Input
                    id="parish-surname-search"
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
        </form>
        <div v-if="searchForm.hasErrors" role="alert">
            <p v-for="(error, key) in searchForm.errors" :key="key">
                {{ error }}
            </p>
        </div>
        <p v-if="searchFailed" role="alert">
            Не ўдалося атрымаць вынікі. Паўтарыце пошук.
        </p>
        <p v-if="searchForm.processing" role="status">Пошук…</p>
        <p>Прозвішчаў у спісе: {{ surnames.total }}</p>
        <p v-if="!surnames.data.length" class="archive-paper p-6">
            {{
                props.search
                    ? `У парафіі «${parish.name_be}» нічога не знойдзена. Змяніце запыт.`
                    : `У парафіі «${parish.name_be}» пакуль няма прозвішчаў. Стварыце новае або далучыце існае.`
            }}
        </p>
        <ul v-else class="archive-paper divide-y">
            <li v-for="surname in surnames.data" :key="surname.id">
                <Link
                    :href="show([parish.id, surname.id])"
                    class="block p-5 font-serif text-xl"
                    >{{
                        surname.name_be || surname.name_ru || surname.name_pl
                    }}</Link
                >
            </li>
        </ul>
        <nav
            aria-label="Старонкі прозвішчаў парафіі"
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
        <section class="archive-paper grid gap-4 p-5">
            <h2 class="text-xl">Далучыць існае прозвішча са слоўніка</h2>
            <form class="grid gap-2" @submit.prevent="search">
                <label for="dictionary-search"
                    >Пошук ва ўсім агульным слоўніку</label
                >
                <div class="flex flex-wrap gap-2">
                    <Input
                        id="dictionary-search"
                        v-model="searchForm.dictionary_q"
                        type="search"
                        maxlength="200"
                        class="sm:flex-1"
                    /><Button :disabled="searchForm.processing"
                        >Знайсці ў слоўніку</Button
                    >
                </div>
            </form>
            <p v-if="dictionary && !dictionary.data.length">
                У слоўніку нічога не знойдзена.
            </p>
            <ul v-if="dictionary" class="divide-y">
                <li
                    v-for="surname in dictionary.data"
                    :key="surname.id"
                    class="flex flex-wrap items-center justify-between gap-3 py-3"
                >
                    <span>{{
                        surname.name_be || surname.name_ru || surname.name_pl
                    }}</span
                    ><Button
                        variant="outline"
                        :disabled="attachment.processing || uncertain"
                        @click="linkSurname(surname.id)"
                        >Далучыць</Button
                    >
                </li>
            </ul>
            <nav
                v-if="dictionary"
                aria-label="Старонкі агульнага слоўніка"
                class="flex flex-wrap items-center gap-3"
            >
                <Link
                    v-if="dictionary.prev_page_url"
                    :href="dictionary.prev_page_url"
                    class="archive-button"
                    >← Папярэдняя</Link
                ><span
                    >{{ dictionary.current_page }} /
                    {{ dictionary.last_page }}</span
                ><Link
                    v-if="dictionary.next_page_url"
                    :href="dictionary.next_page_url"
                    class="archive-button"
                    >Наступная →</Link
                >
            </nav>
            <p
                v-for="(error, key) in attachment.errors"
                :key="key"
                role="alert"
            >
                {{ error }}
            </p>
            <p v-if="attachFailed" role="alert">
                Не ўдалося далучыць прозвішча. Паўтарыце спробу.
            </p>
            <div v-if="uncertain" role="alert" class="grid gap-3">
                <p>
                    Вынік не пацверджаны. Перад паўторам перачытайце спіс
                    парафіі.
                </p>
                <a :href="index.url(parish.id)" target="_blank" rel="noopener"
                    >Адкрыць спіс у новай укладцы</a
                ><Button variant="outline" @click="uncertain = false"
                    >Захаваны стан перачытаны</Button
                >
            </div>
        </section>
        <section class="archive-paper grid gap-3 p-5">
            <h2 class="text-xl">Экспарт у TXT</h2>
            <p>
                Усе прозвішчы парафіі без фільтраў. Напісанні без перакладу на
                выбранай мове прапускаюцца.
            </p>
            <label for="export-language">Мова асноўнага напісання</label
            ><select
                id="export-language"
                v-model="language"
                class="rounded-md border p-2"
            >
                <option value="be">Беларуская</option>
                <option value="ru">Руская</option>
                <option value="pl">Польская</option></select
            ><a
                :href="exportMethod.url(parish.id, { query: { language } })"
                class="archive-button"
                >Спампаваць TXT</a
            >
        </section>
    </div>
</template>
