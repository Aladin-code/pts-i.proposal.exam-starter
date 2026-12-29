<script setup lang="ts">
import { computed, onBeforeUnmount, onMounted, ref } from 'vue';
import { api, errorMessage, fieldErrors, wasAborted } from '../api';
import { statusLabels, transitionLabel } from '../display';
import type {
    Assignee,
    FieldErrors,
    Proposal,
    ProposalStatus,
    TransitionInput,
} from '../types';
import ModalDialog from './ModalDialog.vue';

const props = defineProps<{ proposal: Proposal; target: ProposalStatus }>();
const emit = defineEmits<{ close: []; saved: [proposal: Proposal] }>();
const title = computed(() =>
    transitionLabel(props.proposal.status, props.target),
);
const needsAssignee = computed(
    () =>
        props.target === 'senior-officer-review' || props.target === 'assigned',
);
const assigneeLabel = computed(() =>
    props.target === 'assigned' ? 'Project manager' : 'Senior officer',
);
const requiresComment = computed(
    () =>
        (props.proposal.status === 'senior-officer-review' &&
            props.target === 'division-review') ||
        props.target === 'returned-incomplete' ||
        props.target === 'disapproved',
);
const assignees = ref<Assignee[]>([]);
const assigneeId = ref<number | ''>('');
const comment = ref('');
const loadingAssignees = ref(false);
const assigneeError = ref('');
const pending = ref(false);
const error = ref('');
const errors = ref<FieldErrors>({});
let lookup: AbortController | null = null;

async function loadAssignees(): Promise<void> {
    lookup?.abort();
    const controller = new AbortController();
    lookup = controller;
    loadingAssignees.value = true;
    assigneeError.value = '';
    try {
        const result = await api.assignees(controller.signal);
        if (!controller.signal.aborted) assignees.value = result.data;
    } catch (failure) {
        if (!controller.signal.aborted && !wasAborted(failure))
            assigneeError.value = errorMessage(failure);
    } finally {
        if (!controller.signal.aborted) loadingAssignees.value = false;
    }
}

async function submit(): Promise<void> {
    pending.value = true;
    error.value = '';
    errors.value = {};
    const input: TransitionInput = { to: props.target };
    if (comment.value || requiresComment.value) input.comment = comment.value;
    if (props.target === 'senior-officer-review' && assigneeId.value !== '')
        input.senior_officer_id = assigneeId.value;
    if (props.target === 'assigned' && assigneeId.value !== '')
        input.project_manager_id = assigneeId.value;
    try {
        emit('saved', await api.transition(props.proposal.id, input));
    } catch (failure) {
        error.value = errorMessage(failure);
        errors.value = fieldErrors(failure);
    } finally {
        pending.value = false;
    }
}

onMounted(() => {
    if (needsAssignee.value) void loadAssignees();
});
onBeforeUnmount(() => lookup?.abort());
</script>

<template>
    <ModalDialog :title="title" :busy="pending" @close="emit('close')">
        <form class="modal-body" @submit.prevent="submit">
            <p class="transition-path">
                {{ statusLabels[proposal.status] }}
                <span aria-hidden="true">→</span>
                <strong>{{ statusLabels[target] }}</strong>
            </p>
            <div v-if="error" class="error-banner" role="alert">
                {{ error }}
            </div>
            <fieldset :disabled="pending">
                <div v-if="needsAssignee" class="field">
                    <label for="transition-assignee">{{ assigneeLabel }}</label>
                    <p v-if="loadingAssignees" class="muted" role="status">
                        Loading assignees…
                    </p>
                    <div
                        v-else-if="assigneeError"
                        class="error-banner"
                        role="alert"
                    >
                        {{ assigneeError }}
                        <button
                            type="button"
                            class="text-button"
                            @click="loadAssignees"
                        >
                            Retry
                        </button>
                    </div>
                    <template v-else>
                        <select
                            id="transition-assignee"
                            v-model.number="assigneeId"
                            required
                            :disabled="!assignees.length"
                            :aria-invalid="
                                Boolean(
                                    errors.senior_officer_id ||
                                    errors.project_manager_id,
                                )
                            "
                        >
                            <option value="" disabled>
                                Select {{ assigneeLabel.toLowerCase() }}
                            </option>
                            <option
                                v-for="assignee in assignees"
                                :key="assignee.id"
                                :value="assignee.id"
                            >
                                {{ assignee.name }} · {{ assignee.division }}
                            </option>
                        </select>
                        <p v-if="!assignees.length" class="muted">
                            No eligible assignees are available in your
                            division.
                        </p>
                    </template>
                    <p
                        v-if="
                            errors.senior_officer_id ||
                            errors.project_manager_id
                        "
                        class="field-error"
                    >
                        {{
                            (errors.senior_officer_id ||
                                errors.project_manager_id)?.[0]
                        }}
                    </p>
                </div>
                <div class="field">
                    <label for="transition-comment">
                        Comment
                        <span class="optional">
                            {{
                                requiresComment
                                    ? '(required, max 2000 characters)'
                                    : '(optional)'
                            }}
                        </span>
                    </label>
                    <textarea
                        id="transition-comment"
                        v-model="comment"
                        rows="4"
                        :required="requiresComment"
                        :maxlength="requiresComment ? 2000 : undefined"
                        :aria-invalid="Boolean(errors.comment)"
                    />
                    <p v-if="errors.comment" class="field-error">
                        {{ errors.comment[0] }}
                    </p>
                </div>
                <div class="modal-actions">
                    <button type="button" class="button" @click="emit('close')">
                        Cancel
                    </button>
                    <button
                        class="button button-primary"
                        type="submit"
                        :disabled="
                            pending ||
                            (needsAssignee &&
                                (loadingAssignees ||
                                    !!assigneeError ||
                                    !assignees.length))
                        "
                    >
                        {{ pending ? 'Saving…' : title }}
                    </button>
                </div>
            </fieldset>
        </form>
    </ModalDialog>
</template>
