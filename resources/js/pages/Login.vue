<script setup lang="ts">
import AppButton from '@/components/AppButton.vue';
import CodeStep from '@/components/CodeStep.vue';
import PhoneField from '@/components/PhoneField.vue';
import SiteLayout from '@/layouts/SiteLayout.vue';
import { Head, Link, useForm } from '@inertiajs/vue3';
import { focusFirstError, useLiveErrors } from '@/lib/forms';
import { useSteps } from '@/lib/steps';

const form = useForm({ phone: '', code: '' });
const { step, forward, back } = useSteps(['phone', 'code'], () => form.phone !== '');
useLiveErrors(form, ['phone']);

const sendCode = () => form.post('/login/code', { preserveState: true, onSuccess: () => forward('code'), onError: focusFirstError });

const login = () =>
    form.post('/login', {
        onError: (errors) => {
            if (errors.phone) {
                back('phone');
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
                @back="back('phone')"
            />
        </div>

        <p class="mt-6 text-center text-muted">
            Хотите принимать записи? <Link href="/register" class="link">Создайте календарь</Link>
        </p>
        <p class="mt-2 text-center text-sm text-muted">Клиенту регистрация не нужна: аккаунт появится после первой записи.</p>
    </SiteLayout>
</template>
