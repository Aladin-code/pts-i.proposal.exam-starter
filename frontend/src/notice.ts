import { ref } from 'vue';

export const notice = ref('');

export function notify(message: string): void {
    notice.value = message;
}
