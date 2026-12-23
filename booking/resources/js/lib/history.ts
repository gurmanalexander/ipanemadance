import { onBeforeUnmount, onMounted } from 'vue';

type Handler = (event: PopStateEvent) => boolean;

let handler: Handler | null = null;

/**
 * Подключается в app.ts до Inertia: её собственный обработчик сразу пересоздаёт страницу,
 * поэтому перехватить «Назад» можно только раньше неё.
 */
export function listenToHistory() {
    addEventListener('popstate', (event) => {
        if (handler?.(event)) {
            event.stopImmediatePropagation();
        }
    });
}

/** Страница решает, что делать с «Назад» и «Вперёд». Вернула true — Inertia о переходе не узнает. */
export function onHistoryMove(callback: Handler) {
    onMounted(() => (handler = callback));
    onBeforeUnmount(() => {
        if (handler === callback) {
            handler = null;
        }
    });
}
