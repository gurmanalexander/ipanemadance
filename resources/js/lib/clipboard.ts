import { ref } from 'vue';

export function useCopy() {
    const copied = ref(false);

    async function copy(text: string) {
        try {
            await navigator.clipboard.writeText(text);
        } catch {
            // Без HTTPS браузер не даёт доступ к буферу обмена.
            const field = document.createElement('textarea');
            field.value = text;
            document.body.append(field);
            field.select();
            document.execCommand('copy');
            field.remove();
        }

        copied.value = true;
        setTimeout(() => (copied.value = false), 2000);
    }

    return { copied, copy };
}
