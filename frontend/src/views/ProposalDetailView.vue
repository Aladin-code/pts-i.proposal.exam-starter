<script setup lang="ts">
import { computed, onBeforeUnmount, onMounted, ref } from 'vue';
import { RouterLink, useRoute, useRouter } from 'vue-router';
import { api, errorMessage, wasAborted } from '../api';
import { auth } from '../auth';
import {
    formatDate,
    roleLabels,
    statusLabels,
    transitionLabel,
} from '../display';
import { notify } from '../notice';
import type { Activity, Proposal, ProposalStatus } from '../types';
import StatusBadge from '../components/StatusBadge.vue';
import TransitionDialog from '../components/TransitionDialog.vue';
import DeleteProposalDialog from '../components/DeleteProposalDialog.vue';

const route = useRoute();
const router = useRouter();
const id = String(route.params.id);
const proposal = ref<Proposal | null>(null);
const activities = ref<Activity[]>([]);
const loading = ref(true);
const error = ref('');
const activityLoading = ref(true);
const activityError = ref('');
const target = ref<ProposalStatus | null>(null);
const deleting = ref(false);
let proposalRequest: AbortController | null = null;
let activityRequest: AbortController | null = null;

const canManageDraft = computed(
    () =>
        auth.user?.role === 'proponent' &&
        auth.user.id === proposal.value?.proponent_id &&
        proposal.value?.status === 'draft',
);

async function loadActivities(): Promise<void> {
    activityRequest?.abort();
    const controller = new AbortController();
    activityRequest = controller;
    activityLoading.value = true;
    activityError.value = '';
    try {
        const response = await api.activities(id, controller.signal);
        if (!controller.signal.aborted) activities.value = response.data;
    } catch (failure) {
        if (!controller.signal.aborted && !wasAborted(failure))
            activityError.value = errorMessage(failure);
    } finally {
        if (!controller.signal.aborted) activityLoading.value = false;
    }
}

async function load(): Promise<void> {
    proposalRequest?.abort();
    const controller = new AbortController();
    proposalRequest = controller;
    loading.value = true;
    error.value = '';
    try {
        const response = await api.proposal(id, controller.signal);
        if (!controller.signal.aborted) {
            proposal.value = response;
            void loadActivities();
        }
    } catch (failure) {
        if (!controller.signal.aborted && !wasAborted(failure))
            error.value = errorMessage(failure);
    } finally {
        if (!controller.signal.aborted) loading.value = false;
    }
}

function transitioned(updated: Proposal): void {
    proposal.value = updated;
    target.value = null;
    notify(`Status updated to ${statusLabels[updated.status].toLowerCase()}.`);
    void loadActivities();
}

async function deleted(): Promise<void> {
    deleting.value = false;
    await router.replace({ name: 'proposals' });
    notify('Proposal deleted.');
}

onMounted(() => {
    void load();
});
onBeforeUnmount(() => {
    proposalRequest?.abort();
    activityRequest?.abort();
});
</script>

<template>
    <section>
        <RouterLink class="back-link" to="/proposals">← Proposals</RouterLink>
        <div v-if="loading" class="panel state-panel" role="status">
            <span class="spinner" aria-hidden="true" />
            Loading proposal…
        </div>
        <div v-else-if="error" class="panel state-panel">
            <p class="error-banner" role="alert">{{ error }}</p>
            <button class="button" @click="load">Retry</button>
        </div>
        <template v-else-if="proposal">
            <div class="page-heading detail-heading">
                <div>
                    <p class="eyebrow">
                        Proposal #{{ proposal.id }} · {{ proposal.division }}
                    </p>
                    <h1>{{ proposal.title }}</h1>
                    <StatusBadge :status="proposal.status" />
                </div>
                <div class="heading-actions">
                    <button class="button" @click="load">Refresh</button>
                    <RouterLink
                        v-if="canManageDraft"
                        class="button button-primary"
                        :to="`/proposals/${proposal.id}/edit`"
                    >
                        Edit draft
                    </RouterLink>
                </div>
            </div>
            <div class="detail-grid">
                <section class="panel detail-content">
                    <h2>Proposal details</h2>
                    <p class="description">{{ proposal.description }}</p>
                    <dl class="metadata">
                        <div>
                            <dt>Grant type</dt>
                            <dd>{{ proposal.grant_type.toUpperCase() }}</dd>
                        </div>
                        <div>
                            <dt>Proponent</dt>
                            <dd>#{{ proposal.proponent_id }}</dd>
                        </div>
                        <div>
                            <dt>Senior officer</dt>
                            <dd>
                                {{
                                    proposal.assigned_senior_officer_id
                                        ? `#${proposal.assigned_senior_officer_id}`
                                        : 'Unassigned'
                                }}
                            </dd>
                        </div>
                        <div>
                            <dt>Project manager</dt>
                            <dd>
                                {{
                                    proposal.assigned_project_manager_id
                                        ? `#${proposal.assigned_project_manager_id}`
                                        : 'Unassigned'
                                }}
                            </dd>
                        </div>
                        <div>
                            <dt>Created</dt>
                            <dd>{{ formatDate(proposal.created_at) }}</dd>
                        </div>
                        <div>
                            <dt>Submitted</dt>
                            <dd>{{ formatDate(proposal.submitted_at) }}</dd>
                        </div>
                    </dl>
                </section>
                <aside class="panel action-panel">
                    <h2>Workflow actions</h2>
                    <div
                        v-if="proposal.allowed_transitions.length"
                        class="workflow-buttons"
                    >
                        <button
                            v-for="next in proposal.allowed_transitions"
                            :key="next"
                            class="button button-primary"
                            @click="target = next"
                        >
                            {{ transitionLabel(proposal.status, next) }}
                        </button>
                    </div>
                    <p v-else class="muted">
                        No workflow actions available at this stage.
                    </p>
                    <div v-if="canManageDraft" class="delete-section">
                        <button
                            class="text-button delete-link"
                            @click="deleting = true"
                        >
                            Delete draft
                        </button>
                    </div>
                </aside>
            </div>
            <section class="panel activity-panel">
                <div class="section-heading">
                    <h2>Activity timeline</h2>
                    <span
                        v-if="!activityLoading && !activityError"
                        class="muted"
                    >
                        {{ activities.length }}
                        {{ activities.length === 1 ? 'event' : 'events' }}
                    </span>
                </div>
                <p v-if="activityLoading" class="muted" role="status">
                    Loading activity…
                </p>
                <div v-else-if="activityError">
                    <p class="error-banner" role="alert">{{ activityError }}</p>
                    <button class="button button-small" @click="loadActivities">
                        Retry timeline
                    </button>
                </div>
                <p v-else-if="!activities.length" class="muted">
                    No activity yet.
                </p>
                <ol v-else class="timeline">
                    <li v-for="activity in activities" :key="activity.id">
                        <div class="timeline-heading">
                            <strong>
                                {{ statusLabels[activity.to_status] }}
                            </strong>
                            <time :datetime="activity.created_at">
                                {{ formatDate(activity.created_at) }}
                            </time>
                        </div>
                        <p class="timeline-actor">
                            {{ activity.actor.name }} ·
                            {{ roleLabels[activity.actor.role] }}
                        </p>
                        <p class="timeline-path">
                            {{ statusLabels[activity.from_status] }} →
                            {{ statusLabels[activity.to_status] }}
                        </p>
                        <p v-if="activity.comment" class="timeline-comment">
                            {{ activity.comment }}
                        </p>
                    </li>
                </ol>
            </section>
            <TransitionDialog
                v-if="target"
                :proposal="proposal"
                :target="target"
                @close="target = null"
                @saved="transitioned"
            />
            <DeleteProposalDialog
                v-if="deleting"
                :proposal="proposal"
                @close="deleting = false"
                @deleted="deleted"
            />
        </template>
    </section>
</template>
