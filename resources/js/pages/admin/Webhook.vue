<script setup lang="ts">
import AppButton from '@/components/AppButton.vue';
import AppIcon from '@/components/AppIcon.vue';
import PageLinks from '@/components/PageLinks.vue';
import TextField from '@/components/TextField.vue';
import SiteLayout from '@/layouts/SiteLayout.vue';
import { useCopy } from '@/lib/clipboard';
import { focusFirstError, useLiveErrors } from '@/lib/forms';
import { moment } from '@/lib/dates';
import type { Paginated } from '@/lib/types';
import { Head, router, useForm, usePoll } from '@inertiajs/vue3';
import { computed, ref, watch } from 'vue';

interface Delivery {
    id: string;
    event: 'booking.created' | 'booking.cancelled';
    status: 'pending' | 'delivered' | 'failed';
    attempts: number;
    response_status: number | null;
    error: string | null;
    created_at: string;
    next_attempt_at: string | null;
    payload: { data: { client: { first_name: string; last_name: string | null }; booking: { cancelled_by: 'client' | 'admin' | null } } };
    waits_for_previous: boolean;
    received_by_test_system: boolean;
}

const props = defineProps<{
    settings: { mode: 'off' | 'test' | 'custom'; url: string | null; secret: string; test_available: boolean };
    max_attempts: number;
    deliveries: Paginated<Delivery>;
}>();

const modes = computed(() =>
    [
        { value: 'test', title: 'Тестовая система', text: 'Встроенная имитация. Проверяет подпись и подтверждает получение.' },
        { value: 'custom', title: 'Своя система', text: 'События приходят на ваш адрес: CRM, таблица, бот.' },
        { value: 'off', title: 'Не отправлять', text: 'Записи работают как обычно.' },
    ].filter((mode) => mode.value !== 'test' || props.settings.test_available),
);

const form = useForm({ mode: props.settings.mode, url: props.settings.url ?? '' });
useLiveErrors(form, ['url']);
const save = () => form.put('/admin/webhook', { preserveScroll: true, onSuccess: () => form.defaults(), onError: focusFirstError });

const opened = ref<string | null>(null);
const showSecret = ref(false);
const { copied, copy } = useCopy();
const rotate = () => confirm('Старый ключ сразу перестанет действовать. Обновить?') && router.post('/admin/webhook/secret', {}, { preserveScroll: true });
const retry = (id: string) => router.post(`/admin/webhook/deliveries/${id}/retry`, {}, { preserveScroll: true });

const eventLabel = ({ event, payload }: Delivery) =>
    event === 'booking.cancelled' ? `Отмена ${payload.data.booking.cancelled_by === 'admin' ? 'администратором' : 'клиентом'}` : events[event];

const badge = (delivery: Delivery) => (delivery.status === 'pending' && delivery.error ? { ...statuses.pending, label: 'Повторим позже' } : statuses[delivery.status]);

const events = { 'booking.created': 'Новая запись', 'booking.cancelled': 'Отмена записи' };
const statuses = {
    delivered: { label: 'Доставлено', class: 'bg-accent-soft text-accent-dark' },
    pending: { label: 'В очереди', class: 'bg-warn-soft text-warn' },
    failed: { label: 'Не доставлено', class: 'bg-danger-soft text-danger' },
};

const detail = (delivery: Delivery) => {
    if (delivery.received_by_test_system) {
        return 'Подпись верна, событие принято';
    }

    if (delivery.waits_for_previous) {
        return 'Ждёт, пока уйдёт предыдущее событие этой записи';
    }

    if (delivery.status === 'pending' && !delivery.error) {
        return 'Отправляем…';
    }

    const attempt = `попытка ${delivery.attempts} из ${props.max_attempts}`;

    if (delivery.status === 'pending' && delivery.error && delivery.next_attempt_at) {
        return `${delivery.error}, ${attempt}. Повторим ${moment(delivery.next_attempt_at)}`;
    }

    return delivery.error ?? (delivery.response_status ? `Код ответа ${delivery.response_status}` : '');
};

// Обновляем журнал сами, пока есть недоставленные события.
const { start, stop } = usePoll(3000, { only: ['deliveries'] }, { autoStart: false });
watch(
    () => props.deliveries.data.some((delivery) => delivery.status === 'pending'),
    (isWaiting) => (isWaiting ? start() : stop()),
    { immediate: true },
);
</script>

<template>
    <Head title="Интеграция" />
    <SiteLayout>
        <h1 class="text-3xl font-semibold">Интеграция</h1>
        <p class="mt-2 text-muted">Сервис отправляет webhook о каждой новой записи и о каждой отмене — кто бы ни отменил, клиент или вы.</p>

        <form class="card mt-6 p-4 sm:p-6" @submit.prevent="save">
            <fieldset>
                <legend class="mb-3 text-lg font-semibold">Куда отправлять</legend>
                <div class="grid gap-2 md:grid-cols-3">
                    <label
                        v-for="mode in modes"
                        :key="mode.value"
                        class="rounded-control border p-4 has-focus-visible:outline-2 has-focus-visible:outline-accent"
                        :class="form.mode === mode.value ? 'border-accent bg-accent-soft ring-1 ring-accent' : 'border-line hover:border-field'"
                    >
                        <input v-model="form.mode" type="radio" name="mode" class="sr-only" :value="mode.value" />
                        <span class="font-medium">{{ mode.title }}</span>
                        <span class="mt-0.5 block text-sm text-muted">{{ mode.text }}</span>
                    </label>
                </div>
            </fieldset>

            <TextField v-if="form.mode === 'custom'" v-model="form.url" class="mt-5" label="Адрес" type="url" placeholder="https://example.com/webhook" :error="form.errors.url" />
            <AppButton v-if="form.isDirty" type="submit" class="mt-5" :loading="form.processing">Сохранить</AppButton>

            <details v-if="form.mode !== 'off'" class="group mt-5 border-t border-line pt-4">
                <summary class="flex list-none items-center gap-1 font-medium [&::-webkit-details-marker]:hidden">
                    <AppIcon name="chevron" class="-rotate-90 transition group-open:rotate-0" /> Как проверить подпись
                </summary>
                <div class="mt-3 space-y-3 text-[15px]">
                    <p class="text-muted">
                        Подпись в заголовке <code class="text-ink">X-Webhook-Signature</code> — это <code class="text-ink">sha256=</code> и HMAC-SHA256 от строки «метка времени, точка, тело запроса». Метка — в
                        <code class="text-ink">X-Webhook-Timestamp</code>. Повторы одного события приходят с тем же <code class="text-ink">X-Webhook-Id</code>.
                    </p>
                    <div class="flex flex-wrap items-center gap-2">
                        <span>Ключ:</span>
                        <code class="rounded bg-canvas px-2 py-1 break-all">{{ showSecret ? settings.secret : '•'.repeat(16) }}</code>
                        <AppButton size="sm" variant="ghost" @click="showSecret = !showSecret"><AppIcon name="eye" class="!size-4" /> {{ showSecret ? 'Скрыть' : 'Показать' }}</AppButton>
                        <AppButton size="sm" variant="ghost" @click="copy(settings.secret)"><AppIcon :name="copied ? 'check' : 'copy'" class="!size-4" /> {{ copied ? 'Скопировано' : 'Скопировать' }}</AppButton>
                        <AppButton size="sm" variant="ghost" @click="rotate">Обновить ключ</AppButton>
                    </div>
                </div>
            </details>
        </form>

        <h2 class="mt-10 text-xl font-semibold">Журнал</h2>
        <div v-if="!deliveries.data.length" class="card mt-3 p-8 text-center text-muted">Событий пока нет. Первое появится после записи клиента.</div>
        <ul v-else class="card mt-3 divide-y divide-line" data-testid="journal">
            <li v-for="delivery in deliveries.data" :key="delivery.id" class="p-4 sm:px-6">
                <div class="flex flex-wrap items-center gap-x-4 gap-y-1">
                    <span class="rounded-full px-2.5 py-0.5 text-sm font-medium" :class="badge(delivery).class">{{ badge(delivery).label }}</span>
                    <span class="font-medium">{{ eventLabel(delivery) }}</span>
                    <span class="text-muted">{{ delivery.payload.data.client.first_name }} {{ delivery.payload.data.client.last_name }}</span>
                    <time class="ml-auto text-sm text-muted" :datetime="delivery.created_at">{{ moment(delivery.created_at) }}</time>
                </div>
                <div class="mt-1.5 flex flex-wrap items-start gap-x-4 gap-y-1 text-sm">
                    <span class="py-1 text-muted">{{ detail(delivery) }}</span>
                    <button v-if="delivery.status === 'failed' || (delivery.status === 'pending' && delivery.error)" type="button" class="link py-1" @click="retry(delivery.id)">Отправить сейчас</button>
                    <button type="button" class="py-1 text-muted underline decoration-field/50 underline-offset-3 hover:text-ink" :aria-expanded="opened === delivery.id" @click="opened = opened === delivery.id ? null : delivery.id">
                        {{ opened === delivery.id ? 'Скрыть данные' : 'Что отправлено' }}
                    </button>
                    <pre v-if="opened === delivery.id" class="min-w-0 basis-full overflow-x-auto rounded-control bg-canvas p-3 text-[13px] leading-relaxed" tabindex="0" aria-label="Данные события">{{ JSON.stringify(delivery.payload, null, 2) }}</pre>
                </div>
            </li>
        </ul>
        <PageLinks :current="deliveries.current_page" :last="deliveries.last_page" />
    </SiteLayout>
</template>
