<script setup lang="ts">
import { computed, onBeforeUnmount, onMounted, ref } from 'vue';
import { RouterLink } from 'vue-router';
import { api, errorMessage, wasAborted } from '../api';
import { auth } from '../auth';
import { formatDate, statusLabels } from '../display';
import { grantTypes, statuses } from '../types';
import type { GrantType, PaginatedProposals, ProposalStatus } from '../types';
import StatusBadge from '../components/StatusBadge.vue';

const search = ref('');
const status = ref<ProposalStatus | ''>('');
const grant = ref<GrantType | ''>('');
const perPage = ref(15);
const page = ref(1);
const result = ref<PaginatedProposals | null>(null);
const loading = ref(true);
const error = ref('');
const hasFilters = computed(() =>
    Boolean(search.value.trim() || status.value || grant.value),
);
let request: AbortController | null = null;

async function load(nextPage = 1): Promise<void> {
    request?.abort();
    const controller = new AbortController();
    request = controller;
    loading.value = true;
    error.value = '';
    page.value = nextPage;
    try {
        const response = await api.proposals(
            {
                status: status.value || undefined,
                grant_type: grant.value || undefined,
                q: search.value.trim() || undefined,
                page: nextPage,
                per_page: perPage.value,
            },
            controller.signal,
        );
        if (!controller.signal.aborted) result.value = response;
    } catch (failure) {
        if (!controller.signal.aborted && !wasAborted(failure))
            error.value = errorMessage(failure);
    } finally {
        if (!controller.signal.aborted) loading.value = false;
    }
}

function reset(): void {
    search.value = '';
    status.value = '';
    grant.value = '';
    perPage.value = 15;
    void load();
}

onMounted(() => {
    void load();
});
onBeforeUnmount(() => request?.abort());
</script>

<template>
    <section>
        <div class="page-heading">
            <div>
                <h1>Proposals</h1>
                <p class="muted count-text">
                    {{
                        result
                            ? `${result.meta.total} visible ${result.meta.total === 1 ? 'proposal' : 'proposals'}`
                            : 'Loading your proposals…'
                    }}
                </p>
            </div>
            <RouterLink
                v-if="auth.user?.role === 'proponent'"
                class="button button-primary"
                to="/proposals/new"
            >
                + New proposal
            </RouterLink>
        </div>
        <form class="filter-bar" @submit.prevent="load()">
            <div class="field search-field">
                <label for="search">Search title</label>
                <input
                    id="search"
                    v-model="search"
                    type="search"
                    placeholder="Find a proposal…"
                />
            </div>
            <div class="field">
                <label for="status">Status</label>
                <select id="status" v-model="status">
                    <option value="">All statuses</option>
                    <option
                        v-for="value in statuses"
                        :key="value"
                        :value="value"
                    >
                        {{ statusLabels[value] }}
                    </option>
                </select>
            </div>
            <div class="field">
                <label for="grant">Grant type</label>
                <select id="grant" v-model="grant">
                    <option value="">All grants</option>
                    <option
                        v-for="value in grantTypes"
                        :key="value"
                        :value="value"
                    >
                        {{ value.toUpperCase() }}
                    </option>
                </select>
            </div>
            <button
                class="button button-primary"
                type="submit"
                :disabled="loading"
            >
                Apply
            </button>
            <button
                class="text-button"
                type="button"
                :disabled="loading"
                @click="reset"
            >
                Reset
            </button>
        </form>
        <div class="panel list-panel" :aria-busy="loading">
            <div v-if="loading" class="state-panel" role="status">
                <span class="spinner" aria-hidden="true" />
                Loading proposals…
            </div>
            <div v-else-if="error" class="state-panel">
                <p class="error-banner" role="alert">{{ error }}</p>
                <button class="button" @click="load(page)">Retry</button>
            </div>
            <div v-else-if="!result?.data.length" class="state-panel">
                <h2>No proposals found</h2>
                <p v-if="hasFilters" class="muted">
                    Try another search or reset the filters.
                </p>
                <p v-else-if="auth.user?.role === 'proponent'" class="muted">
                    Use New proposal to create your first draft.
                </p>
                <p v-else class="muted">
                    Proposals will appear here when available to your account.
                </p>
                <button v-if="hasFilters" class="button" @click="reset">
                    Reset filters
                </button>
            </div>
            <div v-else class="table-scroll">
                <table>
                    <thead>
                        <tr>
                            <th scope="col">Proposal</th>
                            <th scope="col">Status</th>
                            <th scope="col" class="division-column">
                                Division
                            </th>
                            <th scope="col" class="date-column">Updated</th>
                        </tr>
                    </thead>
                    <tbody>
                        <tr v-for="proposal in result.data" :key="proposal.id">
                            <td>
                                <RouterLink
                                    class="proposal-title"
                                    :to="`/proposals/${proposal.id}`"
                                >
                                    {{ proposal.title }}
                                </RouterLink>
                                <span class="table-subtitle">
                                    #{{ proposal.id }} ·
                                    {{ proposal.grant_type.toUpperCase() }}
                                    <span class="mobile-division">
                                        · {{ proposal.division }}
                                    </span>
                                </span>
                            </td>
                            <td><StatusBadge :status="proposal.status" /></td>
                            <td class="division-column">
                                {{ proposal.division }}
                            </td>
                            <td class="date-cell">
                                {{ formatDate(proposal.updated_at) }}
                            </td>
                        </tr>
                    </tbody>
                </table>
            </div>
        </div>
        <div
            v-if="result && !loading && !error && result.meta.total"
            class="pagination"
        >
            <div class="page-size">
                <label for="page-size">Per page</label>
                <select
                    id="page-size"
                    v-model.number="perPage"
                    @change="load()"
                >
                    <option
                        v-for="size in [5, 15, 25, 50, 100]"
                        :key="size"
                        :value="size"
                    >
                        {{ size }}
                    </option>
                </select>
                <span>
                    {{ result.meta.from }}–{{ result.meta.to }} of
                    {{ result.meta.total }}
                </span>
            </div>
            <nav class="page-buttons" aria-label="Proposal pagination">
                <button
                    class="button button-small"
                    :disabled="page <= 1"
                    @click="load(page - 1)"
                >
                    Previous
                </button>
                <span>
                    Page {{ result.meta.current_page }} of
                    {{ result.meta.last_page }}
                </span>
                <button
                    class="button button-small"
                    :disabled="page >= result.meta.last_page"
                    @click="load(page + 1)"
                >
                    Next
                </button>
            </nav>
        </div>
    </section>
</template>
