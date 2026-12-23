<script setup lang="ts">
import SiteLayout from '@/layouts/SiteLayout.vue';
import { Head } from '@inertiajs/vue3';

defineProps<{ operator: { name: string | null; contact: string | null }; journal_days: number }>();
</script>

<template>
    <Head title="Как мы обращаемся с данными" />
    <SiteLayout>
        <article class="mx-auto max-w-2xl space-y-8 [&_h2]:text-xl [&_h2]:font-semibold [&_p]:mt-2">
            <h1 class="text-3xl font-semibold">Как мы обращаемся с данными</h1>
            <section>
                <h2>Что мы храним</h2>
                <p>Имя, телефон и записи: к кому, когда, отменена ли запись. Фамилию — если вы её указали. Файлы cookie нужны только для входа. Рекламы и счётчиков посещений нет.</p>
            </section>
            <section>
                <h2>Зачем</h2>
                <p>Чтобы записать вас на выбранное время, пустить в личный кабинет и сообщить об отмене. Для других целей данные не используются.</p>
            </section>
            <section>
                <h2>Кто их видит</h2>
                <p>Администратор, к которому вы записались: имя, телефон и время записи. Если он подключил к календарю свою систему учёта, эти же сведения поступают в неё. Номер телефона получает и служба, которая доставляет SMS.</p>
            </section>
            <section>
                <h2>Сколько хранятся</h2>
                <p>Аккаунт и записи — пока вы не удалите аккаунт. Журнал отправки в системы учёта — {{ journal_days }} дней.</p>
            </section>
            <section>
                <h2>Как удалить</h2>
                <p>Откройте «Мои записи» или «Настройки» и нажмите «Удалить аккаунт». Предстоящие записи отменятся, данные будут стёрты. Сведения, которые уже поступили в систему учёта администратора, может удалить только он.</p>
            </section>
            <section v-if="operator.name || operator.contact">
                <h2>Кто отвечает за данные</h2>
                <p>{{ [operator.name, operator.contact].filter(Boolean).join(', ') }}</p>
            </section>
        </article>
    </SiteLayout>
</template>
