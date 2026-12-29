<script setup lang="ts">
import { onBeforeUnmount, onMounted, ref, useId } from 'vue';

const props = defineProps<{ title: string; busy?: boolean }>();
const emit = defineEmits<{ close: [] }>();
const dialog = ref<HTMLDialogElement | null>(null);
const titleId = useId();

function close(): void {
    if (!props.busy) emit('close');
}

onMounted(() => dialog.value?.showModal());
onBeforeUnmount(() => dialog.value?.close());
</script>

<template>
    <dialog
        ref="dialog"
        class="modal"
        :aria-labelledby="titleId"
        @cancel.prevent="close"
        @click="$event.target === $event.currentTarget && close()"
    >
        <div class="modal-header">
            <h2 :id="titleId">{{ title }}</h2>
            <button
                class="close-button"
                type="button"
                aria-label="Close dialog"
                :disabled="busy"
                @click="close"
            >
                ×
            </button>
        </div>
        <slot />
    </dialog>
</template>
