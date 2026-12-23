<script setup lang="ts">
import AppButton from '@/components/AppButton.vue';
import SiteLayout from '@/layouts/SiteLayout.vue';
import { Head } from '@inertiajs/vue3';
import { computed } from 'vue';

const props = defineProps<{ status: number }>();

const messages: Record<number, [string, string]> = {
    400: ['Запрос не удалось прочитать', 'Обновите страницу и попробуйте ещё раз.'],
    403: ['Сюда нет доступа', 'Эта страница или запись принадлежит другому аккаунту.'],
    404: ['Страница не найдена', 'Проверьте ссылку: возможно, она скопирована не полностью.'],
    429: ['Слишком много запросов', 'Подождите минуту и обновите страницу.'],
    503: ['Обновляем сервис', 'Скоро вернёмся. Обновите страницу через пару минут.'],
};
const message = computed(() => messages[props.status] ?? ['Что-то сломалось', 'Мы уже знаем об ошибке. Попробуйте ещё раз чуть позже.']);
</script>

<template>
    <Head :title="message[0]" />
    <SiteLayout width="narrow">
        <div class="py-12 text-center">
            <h1 class="text-3xl font-semibold">{{ message[0] }}</h1>
            <p class="mt-3 text-muted">{{ message[1] }}</p>
            <AppButton href="/" variant="secondary" class="mt-8">На главную</AppButton>
        </div>
    </SiteLayout>
</template>
