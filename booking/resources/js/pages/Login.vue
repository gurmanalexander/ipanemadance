<script setup lang="ts">
import AppButton from '@/components/AppButton.vue';
import CodeStep from '@/components/CodeStep.vue';
import PhoneField from '@/components/PhoneField.vue';
import SiteLayout from '@/layouts/SiteLayout.vue';
import { Head, Link, useForm } from '@inertiajs/vue3';
import { draftPhone, focusFirstError, useLiveErrors } from '@/lib/forms';
import { ref } from 'vue';

const step = ref<'phone' | 'code'>('phone');
const form = useForm({ phone: '', code: '' });
const notFound = ref(false);
useLiveErrors(form, ['phone']);

const sendCode = () => form.post('/login/code', { preserveState: true, onSuccess: () => (step.value = 'code'), onError: focusFirstError });

const login = () =>
    form.post('/login', {
        onError: (errors) => {
            if (errors.phone) {
                notFound.value = true;
                draftPhone.value = form.phone;
                step.value = 'phone';
                form.code = '';
            }
        },
    });
</script>

<template>
    <Head title="Вход" />
    <SiteLayout width="narrow">
        <h1 class="text-3xl font-semibold">Вход</h1>

        <div class="card mt-6 p-5 sm:p-6">
            <form v-if="step === 'phone'" class="space-y-5" @submit.prevent="sendCode">
                <PhoneField v-model="form.phone" :error="form.errors.phone" hint="Пришлём код подтверждения" />
                <AppButton type="submit" class="w-full" :loading="form.processing">Получить код</AppButton>
            </form>
            <CodeStep
                v-else
                v-model="form.code"
                :phone="form.phone"
                :error="form.errors.code ?? form.errors.phone"
                :loading="form.processing"
                action="Войти"
                @submit="login"
                @resend="sendCode"
                @back="step = 'phone'"
            />
        </div>

        <p class="mt-6 text-center text-muted" :class="{ 'font-medium !text-ink': notFound }">
            Хотите принимать записи? <Link href="/register" class="link">Создайте календарь</Link>
        </p>
        <p class="mt-2 text-center text-sm text-muted">Клиенту регистрация не нужна: аккаунт появится после первой записи.</p>
    </SiteLayout>
</template>
