import type { InertiaForm } from '@inertiajs/vue3';
import { nextTick, ref, watch } from 'vue';

/** Ошибка исчезает, как только человек начал исправлять поле, а не после следующей отправки. */
export function useLiveErrors<T extends object>(form: InertiaForm<T>, fields: (keyof T & string)[]) {
    for (const field of fields) {
        watch(
            () => form[field as keyof typeof form],
            () => form.clearErrors(field as never),
        );
    }
}

export async function focusFirstError() {
    await nextTick();
    document.querySelector<HTMLElement>('[aria-invalid="true"]')?.focus();
}

/** Номер, введённый при входе. Переносим его в регистрацию, минуя адресную строку: телефону не место в логах. */
export const draftPhone = ref('');
