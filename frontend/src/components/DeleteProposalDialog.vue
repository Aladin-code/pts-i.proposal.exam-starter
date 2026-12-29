<script setup lang="ts">
import { ref } from 'vue';
import { api, errorMessage } from '../api';
import type { Proposal } from '../types';
import ModalDialog from './ModalDialog.vue';

const props = defineProps<{ proposal: Proposal }>();
const emit = defineEmits<{ close: []; deleted: [] }>();
const pending = ref(false);
const error = ref('');

async function remove(): Promise<void> {
    pending.value = true;
    error.value = '';
    try {
        await api.deleteProposal(props.proposal.id);
        emit('deleted');
    } catch (failure) {
        error.value = errorMessage(failure);
    } finally {
        pending.value = false;
    }
}
</script>

<template>
    <ModalDialog
        title="Delete proposal?"
        :busy="pending"
        @close="emit('close')"
    >
        <div class="modal-body">
            <p class="delete-description">
                “{{ proposal.title }}” will be permanently removed.
            </p>
            <div v-if="error" class="error-banner" role="alert">
                {{ error }}
            </div>
            <div class="modal-actions">
                <button
                    class="button"
                    :disabled="pending"
                    @click="emit('close')"
                >
                    Cancel
                </button>
                <button
                    class="button button-primary"
                    :disabled="pending"
                    @click="remove"
                >
                    {{ pending ? 'Deleting…' : 'Delete proposal' }}
                </button>
            </div>
        </div>
    </ModalDialog>
</template>
