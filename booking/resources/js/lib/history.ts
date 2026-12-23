import { onBeforeUnmount, onMounted } from 'vue';

type Handler = (event: PopStateEvent) => boolean;

let handler: Handler | null = null;
let isRestored = false;

/**
 * Подключается в app.ts до Inertia: её собственный обработчик сразу пересоздаёт страницу,
 * поэтому перехватить «Назад» можно только раньше неё.
 */
export function listenToHistory() {
    addEventListener('popstate', (event) => {
        if (handler?.(event)) {
            event.stopImmediatePropagation();
        } else {
            isRestored = true;
        }
    });
}

/** Страница открыта кнопкой «Назад» или «Вперёд»: данные на ней сохранённые и могли устареть. */
export function wasRestored() {
    const result = isRestored;
    isRestored = false;

    return result;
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
