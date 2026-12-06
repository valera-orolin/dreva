<script setup lang="ts">
import { Head, Link, router, useForm } from '@inertiajs/vue3';
import { ref } from 'vue';
import Heading from '@/components/archive/ArchiveHeading.vue';
import ConfirmDeletion from '@/components/archive/ConfirmDeletion.vue';
import EditPanel from '@/components/archive/EditPanel.vue';
import SurnameForm from '@/components/archive/SurnameForm.vue';
import { Button } from '@/components/ui/button';
import { destroy, show } from '@/routes/archive/surnames';
import {
    destroy as detach,
    index as parishIndex,
} from '@/routes/archive/parish-surnames';
import type { Parish, Surname } from '@/types/archive';
const props = defineProps<{
    surname: Surname;
    parish?: Parish;
    parishes?: Parish[];
}>();
const deletion = useForm({ confirmed: true });
const uncertain = ref(false);
const failed = ref(false);
const loading = ref(false);
const loadError = ref(false);
function loadParishes() {
    if (props.parish) return;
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
function remove() {
    deletion.submit(
        props.parish
            ? detach([props.parish.id, props.surname.id])
            : destroy(props.surname.id),
        {
            onNetworkError: () => {
                uncertain.value = true;
                return false;
            },
            onHttpException: () => {
                failed.value = true;
                return false;
            },
        },
    );
}
</script>
<template>
    <div class="archive-page grid gap-6">
        <Head
            :title="
                surname.name_be ||
                surname.name_ru ||
                surname.name_pl ||
                'Прозвішча'
            "
        />
        <Heading
            :title="
                surname.name_be ||
                surname.name_ru ||
                surname.name_pl ||
                'Прозвішча'
            "
            :eyebrow="parish ? parish.name_be : 'Агульны слоўнік'"
        >
            <EditPanel
                title="Рэдагаваць прозвішча"
                variant="outline"
                :loading="loading"
                :load-error="loadError"
                @open="loadParishes"
                v-slot="{ setProcessing, closeAfterSave }"
                ><SurnameForm
                    :surname="surname"
                    :parish="parish"
                    :parishes="parishes"
                    @processing="setProcessing"
                    @saved="closeAfterSave"
            /></EditPanel>
            <ConfirmDeletion
                :title="
                    parish
                        ? 'Адлучыць прозвішча ад парафіі?'
                        : 'Выдаліць прозвішча назаўсёды?'
                "
                :description="
                    parish
                        ? 'Прозвішча застанецца ў агульным слоўніку і іншых парафіях.'
                        : 'Запіс будзе выдалены з агульнага слоўніка і ўсіх звязаных парафій. Гэта дзеянне незваротнае.'
                "
                :processing="deletion.processing"
                :errors="deletion.errors"
                :uncertain="uncertain"
                @confirm="remove"
                >{{
                    parish ? 'Адлучыць ад парафіі' : 'Выдаліць назаўсёды'
                }}</ConfirmDeletion
            >
        </Heading>
        <p v-if="failed" role="alert">Не ўдалося выдаліць. Паўтарыце спробу.</p>
        <div v-if="uncertain" role="alert" class="grid gap-3">
            <a
                :href="
                    parish ? parishIndex.url(parish.id) : show.url(surname.id)
                "
                target="_blank"
                rel="noopener"
                >Перачытаць захаваны стан у новай укладцы</a
            ><Button variant="outline" @click="uncertain = false"
                >Захаваны стан перачытаны</Button
            >
        </div>
        <dl class="archive-paper grid gap-4 p-5">
            <div>
                <dt>Па-беларуску</dt>
                <dd class="font-serif text-xl">
                    {{ surname.name_be || 'Не пазначана' }}
                </dd>
            </div>
            <div>
                <dt>Па-руску</dt>
                <dd class="font-serif text-xl">
                    {{ surname.name_ru || 'Не пазначана' }}
                </dd>
            </div>
            <div>
                <dt>Па-польску</dt>
                <dd class="font-serif text-xl">
                    {{ surname.name_pl || 'Не пазначана' }}
                </dd>
            </div>
        </dl>
        <section class="archive-paper grid gap-3 p-5">
            <h2 class="text-xl">Дадатковыя напісанні</h2>
            <p v-if="!surname.alternative_names.length">
                Няма дадатковых напісанняў.
            </p>
            <ul v-else>
                <li
                    v-for="(row, position) in surname.alternative_names"
                    :key="position"
                >
                    {{ row.name }}{{ row.language ? ` (${row.language})` : '' }}
                </li>
            </ul>
        </section>
        <section class="archive-paper grid gap-3 p-5">
            <h2 class="text-xl">Звязаныя парафіі</h2>
            <p v-if="!surname.parishes?.length">Няма звязаных парафій.</p>
            <ul v-else>
                <li v-for="row in surname.parishes" :key="row.id">
                    <Link :href="parishIndex(row.id)">{{ row.name_be }}</Link>
                </li>
            </ul>
        </section>
        <Link v-if="parish" :href="show(surname.id)" class="archive-button"
            >Адкрыць у агульным слоўніку</Link
        >
    </div>
</template>
