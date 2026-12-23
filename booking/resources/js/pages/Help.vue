<script setup lang="ts">
import AppIcon from '@/components/AppIcon.vue';
import SiteLayout from '@/layouts/SiteLayout.vue';
import { help, type Audience } from '@/lib/help';
import { Head, Link } from '@inertiajs/vue3';
import { computed } from 'vue';

const props = defineProps<{ audience: Audience }>();

const section = computed(() => help[props.audience]);
const tabs = Object.entries(help).map(([id, { title }]) => ({ id, title }));
</script>

<template>
    <Head title="Помощь" />
    <SiteLayout>
        <div class="mx-auto max-w-2xl">
            <h1 class="text-3xl font-semibold">Помощь</h1>

            <nav class="mt-5 flex gap-6 border-b border-line" aria-label="Для кого">
                <Link
                    v-for="tab in tabs"
                    :key="tab.id"
                    :href="`/help/${tab.id}`"
                    :aria-current="tab.id === audience ? 'page' : undefined"
                    class="-mb-px border-b-2 py-2.5 font-medium"
                    :class="tab.id === audience ? 'border-accent text-ink' : 'border-transparent text-muted hover:text-ink'"
                    >{{ tab.title }}</Link
                >
            </nav>

            <figure class="mt-6">
                <video :key="audience" class="aspect-video w-full rounded-card bg-ink" controls playsinline preload="none" :poster="`/help-media/${section.video.file}.jpg`" :src="`/help-media/${section.video.file}.mp4`" :aria-label="section.video.title" />
                <figcaption class="mt-2 text-sm text-muted">{{ section.video.title }}. Можно смотреть без звука: есть титры.</figcaption>
            </figure>

            <h2 class="mt-10 text-xl font-semibold">Частые вопросы</h2>
            <div class="card mt-3 divide-y divide-line">
                <details v-for="item in section.questions" :key="item.question" class="group">
                    <summary class="flex list-none items-center justify-between gap-4 px-4 py-3.5 font-medium sm:px-6 [&::-webkit-details-marker]:hidden">
                        {{ item.question }} <AppIcon name="chevron" class="shrink-0 text-muted transition group-open:rotate-180" />
                    </summary>
                    <p class="px-4 pb-4 text-muted sm:px-6">{{ item.answer }}</p>
                </details>
            </div>

            <template v-if="audience === 'admin'">
                <h2 class="mt-10 text-xl font-semibold">Когда всё идёт не по плану</h2>
                <video class="mt-3 aspect-video w-full rounded-card bg-ink" controls playsinline preload="none" :poster="'/help-media/cases.jpg'" :src="'/help-media/cases.mp4'" aria-label="Ошибки, занятые места, отмены и сбои" />
                <p class="mt-2 text-sm text-muted">Ошибки в форме, занятые места, отмены и сбои внешней системы.</p>
            </template>
        </div>
    </SiteLayout>
</template>
