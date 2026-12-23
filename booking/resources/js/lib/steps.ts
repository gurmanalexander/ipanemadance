import { onHistoryMove } from '@/lib/history';
import { onBeforeUnmount, onMounted, ref } from 'vue';

/**
 * Шаги внутри одной страницы, по которым работает кнопка «Назад» браузера.
 * Без этого «Назад» на втором шаге закрывал бы календарь вместе с введёнными данными.
 */
export function useSteps<T extends string>(order: readonly [T, ...T[]], isAllowed: (step: T) => boolean) {
    const step = ref<T>(order[0]);
    let pushed = false;

    const mark = (value: string) => history.replaceState({ ...history.state, step: value }, '');

    function forward(next: T) {
        if (step.value === next) {
            return;
        }

        mark(step.value);
        history.pushState({ ...history.state, step: next }, '');
        pushed = true;
        step.value = next;
    }

    function back(target: T) {
        const distance = order.indexOf(step.value) - order.indexOf(target);

        if (distance > 0) {
            // Экран меняем сразу, а запись в истории догонит.
            step.value = target;
            history.go(-distance);
        }
    }

    onHistoryMove((event) => {
        if (!pushed) {
            return false;
        }

        // Это переход между шагами, а не между страницами: Inertia не должна пересоздавать компонент.
        const target = order.find((item) => item === event.state?.step) ?? order[0];
        step.value = isAllowed(target) ? target : order[0];

        return true;
    });

    onMounted(() => {
        // Inertia перезаписывает состояние текущей записи (например, позицию прокрутки) и стёрла бы наш шаг.
        history.replaceState = (state, ...rest) => History.prototype.replaceState.call(history, { step: history.state?.step, ...state }, ...rest);
    });
    onBeforeUnmount(() => delete (history as Partial<History>).replaceState);

    return { step, forward, back };
}
