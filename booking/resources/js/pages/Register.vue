<script setup lang="ts">
import AppButton from '@/components/AppButton.vue';
import CodeStep from '@/components/CodeStep.vue';
import PhoneField from '@/components/PhoneField.vue';
import TextField from '@/components/TextField.vue';
import SiteLayout from '@/layouts/SiteLayout.vue';
import type { Shared } from '@/lib/types';
import { Head, Link, useForm, usePage } from '@inertiajs/vue3';
import { focusFirstError, useLiveErrors } from '@/lib/forms';
import { useSteps } from '@/lib/steps';
import { ref, watch } from 'vue';

const props = defineProps<{ verified_phone: string | null }>();

const user = usePage<Shared>().props.user;
const form = useForm({
    first_name: user?.first_name ?? '',
    last_name: user?.last_name ?? '',
    phone: props.verified_phone ?? '',
    business_name: '',
    timezone: Intl.DateTimeFormat().resolvedOptions().timeZone,
    code: '',
});

const { step, forward, back } = useSteps(['form', 'code'], () => form.phone !== '');
useLiveErrors(form, ['first_name', 'last_name', 'phone', 'business_name']);

// Пришли от входа с новым номером. Возможно, это клиент, который искал свои записи.
const asksWhy = ref(props.verified_phone !== null && !user);

// В соседней вкладке мог войти другой человек: берём его номер.
watch(
    () => props.verified_phone,
    (phone) => phone && (form.phone = phone),
);

const sendCode = () => form.post('/register/code', { preserveState: true, onSuccess: () => forward('code'), onError: focusFirstError });
const register = () => form.post('/register', { onError: focusFirstError });
</script>

<template>
    <Head title="Создать календарь" />
    <SiteLayout width="narrow">
        <template v-if="asksWhy">
            <h1 class="text-3xl font-semibold">Записей пока нет</h1>
            <p class="mt-2 text-muted">Номер <span class="whitespace-nowrap text-ink">{{ verified_phone }}</span> подтверждён, но в сервисе он новый.</p>
            <div class="card mt-6 divide-y divide-line">
                <section class="p-5 sm:p-6">
                    <h2 class="font-semibold">Хотите записаться?</h2>
                    <p class="mt-1 text-muted">Откройте ссылку, которую вам прислали. Код больше не понадобится.</p>
                </section>
                <section class="p-5 sm:p-6">
                    <h2 class="font-semibold">Принимаете клиентов?</h2>
                    <p class="mt-1 mb-4 text-muted">Создайте календарь. Осталось указать имя.</p>
                    <AppButton @click="asksWhy = false">Создать календарь</AppButton>
                </section>
            </div>
            <p class="mt-6 text-center"><Link href="/login" class="link">Войти с другим номером</Link></p>
        </template>

        <template v-else>
        <h1 class="text-3xl font-semibold">Создать календарь</h1>
        <p v-if="verified_phone" class="mt-2 text-muted">Номер <span class="whitespace-nowrap text-ink">{{ verified_phone }}</span> подтверждён.</p>

        <div class="card mt-6 p-5 sm:p-6">
            <form v-if="step === 'form'" class="space-y-5" @submit.prevent="verified_phone ? register() : sendCode()">
                <TextField v-model="form.first_name" label="Имя" :error="form.errors.first_name" autocomplete="given-name" :maxlength="60" />
                <TextField v-model="form.last_name" label="Фамилия" optional :error="form.errors.last_name" autocomplete="family-name" :maxlength="60" />
                <PhoneField v-if="!verified_phone" v-model="form.phone" :error="form.errors.phone" hint="По нему вы будете входить. Пришлём код" />
                <TextField
                    v-model="form.business_name"
                    label="Название бизнеса"
                    optional
                    :error="form.errors.business_name"
                    autocomplete="organization"
                    hint="Если не указать, клиенты увидят ваше имя"
                    :maxlength="80"
                />
                <AppButton type="submit" class="w-full" :loading="form.processing">{{ verified_phone ? 'Создать календарь' : 'Получить код' }}</AppButton>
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
                @back="back('form')"
            />
        </div>

        <p v-if="!user && !verified_phone" class="mt-6 text-center text-muted">Уже есть календарь? <Link href="/login" class="link">Войдите</Link></p>
        </template>
    </SiteLayout>
</template>
