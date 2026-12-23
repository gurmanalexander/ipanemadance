import { router } from '@inertiajs/vue3';
import { onHistoryMove } from '@/lib/history';
import { onBeforeUnmount, onMounted } from 'vue';

const QUESTION = 'Изменения не сохранены. Уйти со страницы?';

/** Спрашивает перед уходом со страницы: по ссылке, кнопкой «Назад», при выходе и закрытии вкладки. */
export function useUnsavedGuard(isUnsaved: () => boolean) {
    let returning = false;

    const onUnload = (event: BeforeUnloadEvent) => isUnsaved() && event.preventDefault();

    onHistoryMove(() => {
        if (returning) {
            returning = false;

            return true;
        }

        if (isUnsaved() && !confirm(QUESTION)) {
            returning = true;
            history.forward();

            return true;
        }

        return false;
    });

    const stop = router.on('before', ({ detail: { visit } }) => {
        const leaves = visit.url.pathname !== location.pathname;

        if (leaves && !visit.prefetch && isUnsaved()) {
            return confirm(QUESTION);
        }
    });

    onMounted(() => addEventListener('beforeunload', onUnload));
    onBeforeUnmount(() => {
        removeEventListener('beforeunload', onUnload);
        stop();
    });
}
