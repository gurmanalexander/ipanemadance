<script setup lang="ts">
import AppButton from '@/components/AppButton.vue';
import DeleteAccount from '@/components/DeleteAccount.vue';
import FormField from '@/components/FormField.vue';
import TextField from '@/components/TextField.vue';
import SiteLayout from '@/layouts/SiteLayout.vue';
import { focusFirstError, useLiveErrors } from '@/lib/forms';
import { Head, useForm } from '@inertiajs/vue3';

const props = defineProps<{
    profile: { first_name: string; last_name: string | null; phone_label: string; business_name: string | null; timezone: string };
    timezones: { value: string; label: string }[];
}>();

const { phone_label, ...fields } = props.profile;
const form = useForm(fields);
useLiveErrors(form, ['first_name', 'last_name', 'business_name']);
const save = () => form.put('/admin/settings', { preserveScroll: true, onSuccess: () => form.defaults(), onError: focusFirstError });
</script>

<template>
    <Head title="Настройки" />
    <SiteLayout>
        <div class="mx-auto max-w-xl">
            <h1 class="text-3xl font-semibold">Настройки</h1>
            <form class="card mt-6 space-y-5 p-5 sm:p-6" @submit.prevent="save">
                <TextField v-model="form.business_name" label="Название бизнеса" optional :error="form.errors.business_name" hint="Если оставить пустым, клиенты увидят ваше имя" :maxlength="80" />
                <div class="grid gap-5 sm:grid-cols-2">
                    <TextField v-model="form.first_name" label="Имя" :error="form.errors.first_name" autocomplete="given-name" :maxlength="60" />
                    <TextField v-model="form.last_name" label="Фамилия" optional :error="form.errors.last_name" autocomplete="family-name" :maxlength="60" />
                </div>
                <FormField v-slot="field" label="Часовой пояс" :error="form.errors.timezone" hint="Время уже созданных записей не сдвинется">
                    <select :id="field.id" v-model="form.timezone" class="control" :aria-describedby="field.describedby">
                        <option v-for="timezone in timezones" :key="timezone.value" :value="timezone.value">{{ timezone.label }}</option>
                    </select>
                </FormField>
                <p class="text-muted">
                    Телефон для входа: <span class="whitespace-nowrap text-ink">{{ phone_label }}</span>
                </p>
                <AppButton type="submit" :loading="form.processing" :disabled="!form.isDirty">Сохранить</AppButton>
            </form>
            <div class="mt-8">
                <DeleteAccount>Мы сотрём календарь, расписание и все записи. Ссылка перестанет работать. Восстановить аккаунт не получится.</DeleteAccount>
            </div>
        </div>
    </SiteLayout>
</template>
