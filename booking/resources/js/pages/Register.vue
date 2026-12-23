<script setup lang="ts">
import AppButton from '@/components/AppButton.vue';
import CodeStep from '@/components/CodeStep.vue';
import PhoneField from '@/components/PhoneField.vue';
import TextField from '@/components/TextField.vue';
import SiteLayout from '@/layouts/SiteLayout.vue';
import type { Shared } from '@/lib/types';
import { Head, Link, useForm, usePage } from '@inertiajs/vue3';
import { draftPhone, focusFirstError, useLiveErrors } from '@/lib/forms';
import { ref } from 'vue';

const user = usePage<Shared>().props.user;
const step = ref<'form' | 'code'>('form');
const form = useForm({
    first_name: user?.first_name ?? '',
    last_name: user?.last_name ?? '',
    phone: user?.phone_label ?? draftPhone.value,
    business_name: '',
    timezone: Intl.DateTimeFormat().resolvedOptions().timeZone,
    code: '',
});

useLiveErrors(form, ['first_name', 'last_name', 'phone', 'business_name']);

const sendCode = () => form.post('/register/code', { preserveState: true, onSuccess: () => (step.value = 'code'), onError: focusFirstError });
const register = () => form.post('/register');
</script>

<template>
    <Head title="Создать календарь" />
    <SiteLayout width="narrow">
        <h1 class="text-3xl font-semibold">Создать календарь</h1>

        <div class="card mt-6 p-5 sm:p-6">
            <form v-if="step === 'form'" class="space-y-5" @submit.prevent="sendCode">
                <TextField v-model="form.first_name" label="Имя" :error="form.errors.first_name" autocomplete="given-name" :maxlength="60" />
                <TextField v-model="form.last_name" label="Фамилия" :error="form.errors.last_name" autocomplete="family-name" :maxlength="60" />
                <PhoneField v-model="form.phone" :error="form.errors.phone" hint="По нему вы будете входить. Пришлём код" />
                <TextField
                    v-model="form.business_name"
                    label="Название бизнеса"
                    optional
                    :error="form.errors.business_name"
                    autocomplete="organization"
                    hint="Если не указать, клиенты увидят ваше имя"
                    :maxlength="80"
                />
                <AppButton type="submit" class="w-full" :loading="form.processing">Получить код</AppButton>
            </form>
            <CodeStep
                v-else
                v-model="form.code"
                :phone="form.phone"
                :error="form.errors.code ?? form.errors.phone"
                :loading="form.processing"
                action="Подтвердить"
                @submit="register"
                @resend="sendCode"
                @back="step = 'form'"
            />
        </div>

        <p v-if="!user" class="mt-6 text-center text-muted">Уже есть календарь? <Link href="/login" class="link">Войдите</Link></p>
    </SiteLayout>
</template>
