import { router } from '@inertiajs/vue3';
import { ref } from 'vue';

/** Сообщение, которое появилось в браузере, а не пришло с сервера. */
export const localNotice = ref<string | null>(null);

/** Без этого при обрыве связи кнопка просто переставала бы крутиться, и человек не знал бы, сработала ли она. */
export function reportFailedRequests() {
    router.on('networkError', (event) => {
        event.preventDefault();
        localNotice.value = 'Нет связи. Действие не выполнено: проверьте интернет и повторите.';
    });

    router.on('httpException', (event) => {
        event.preventDefault();
        localNotice.value = 'Сервер не ответил как обычно. Проверьте, выполнилось ли действие, и повторите.';
    });
}
