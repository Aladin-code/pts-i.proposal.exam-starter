<script setup lang="ts">
import { onBeforeUnmount, onMounted, reactive, ref } from 'vue';
import { RouterLink, useRoute, useRouter } from 'vue-router';
import { api, errorMessage, fieldErrors, wasAborted } from '../api';
import { auth } from '../auth';
import { notify } from '../notice';
import { grantTypes } from '../types';
import type { FieldErrors, Proposal, ProposalInput } from '../types';

const route = useRoute();
const router = useRouter();
const editing = route.name === 'proposal-edit';
const original = ref<Proposal | null>(null);
const form = reactive<ProposalInput>({
    title: '',
    description: '',
    grant_type: 'ips',
});
const loading = ref(editing);
const allowed = ref(auth.user?.role === 'proponent');
const pending = ref(false);
const error = ref('');
const errors = ref<FieldErrors>({});
let request: AbortController | null = null;

async function load(): Promise<void> {
    request?.abort();
    const controller = new AbortController();
    request = controller;
    loading.value = true;
    error.value = '';
    try {
        const proposal = await api.proposal(
            String(route.params.id),
            controller.signal,
        );
        if (controller.signal.aborted) return;
        original.value = proposal;
        allowed.value =
            auth.user?.role === 'proponent' &&
            auth.user.id === proposal.proponent_id &&
            proposal.status === 'draft';
        Object.assign(form, {
            title: proposal.title,
            description: proposal.description,
            grant_type: proposal.grant_type,
        });
    } catch (failure) {
        if (!controller.signal.aborted && !wasAborted(failure))
            error.value = errorMessage(failure);
    } finally {
        if (!controller.signal.aborted) loading.value = false;
    }
}

async function save(): Promise<void> {
    pending.value = true;
    error.value = '';
    errors.value = {};
    try {
        const input = {
            title: form.title,
            description: form.description,
            grant_type: form.grant_type,
        };
        const proposal =
            editing && original.value
                ? await api.updateProposal(original.value.id, input)
                : await api.createProposal(input);
        await router.push({
            name: 'proposal-detail',
            params: { id: proposal.id },
        });
        notify(editing ? 'Draft updated.' : 'Draft created.');
    } catch (failure) {
        error.value = errorMessage(failure);
        errors.value = fieldErrors(failure);
    } finally {
        pending.value = false;
    }
}

function cancel(): void {
    void router.push(editing ? `/proposals/${route.params.id}` : '/proposals');
}

onMounted(() => {
    if (editing) void load();
});
onBeforeUnmount(() => request?.abort());
</script>

<template>
    <section class="form-page">
        <RouterLink
            class="back-link"
            :to="editing ? `/proposals/${route.params.id}` : '/proposals'"
        >
            ← {{ editing ? 'Proposal' : 'Proposals' }}
        </RouterLink>
        <div class="page-heading">
            <div>
                <p class="eyebrow">
                    {{
                        editing
                            ? `Proposal #${route.params.id}`
                            : 'Draft proposal'
                    }}
                </p>
                <h1>{{ editing ? 'Edit proposal' : 'New proposal' }}</h1>
            </div>
        </div>
        <div v-if="loading" class="panel state-panel" role="status">
            Loading draft…
        </div>
        <div v-else-if="editing && !original" class="panel state-panel">
            <p class="error-banner" role="alert">{{ error }}</p>
            <button class="button" @click="load">Retry</button>
        </div>
        <div v-else-if="!allowed" class="panel state-panel">
            <p role="alert">
                {{
                    editing
                        ? 'Only your own draft proposals can be edited.'
                        : 'Only proponents can create proposals.'
                }}
            </p>
            <RouterLink class="button" to="/proposals">
                Back to proposals
            </RouterLink>
        </div>
        <form v-else class="panel proposal-form" @submit.prevent="save">
            <div v-if="error" class="error-banner" role="alert">
                {{ error }}
            </div>
            <fieldset :disabled="pending">
                <div class="field">
                    <div class="field-heading">
                        <label for="title">Title</label>
                        <span class="muted">{{ form.title.length }} / 255</span>
                    </div>
                    <input
                        id="title"
                        v-model="form.title"
                        maxlength="255"
                        required
                        :aria-invalid="Boolean(errors.title)"
                        placeholder="Give your research proposal a clear title"
                    />
                    <p v-if="errors.title" class="field-error">
                        {{ errors.title[0] }}
                    </p>
                </div>
                <div class="field">
                    <label for="grant-type">Grant type</label>
                    <select
                        id="grant-type"
                        v-model="form.grant_type"
                        required
                        :aria-invalid="Boolean(errors.grant_type)"
                    >
                        <option
                            v-for="grant in grantTypes"
                            :key="grant"
                            :value="grant"
                        >
                            {{ grant.toUpperCase() }}
                        </option>
                    </select>
                    <p v-if="errors.grant_type" class="field-error">
                        {{ errors.grant_type[0] }}
                    </p>
                </div>
                <div class="field">
                    <div class="field-heading">
                        <label for="description">Description</label>
                        <span class="muted">
                            {{ form.description.length }} / 5000
                        </span>
                    </div>
                    <textarea
                        id="description"
                        v-model="form.description"
                        rows="9"
                        maxlength="5000"
                        required
                        :aria-invalid="Boolean(errors.description)"
                        placeholder="Describe the purpose and scope of the research"
                    />
                    <p v-if="errors.description" class="field-error">
                        {{ errors.description[0] }}
                    </p>
                </div>
                <div class="form-actions">
                    <button class="button" type="button" @click="cancel">
                        Cancel
                    </button>
                    <button class="button button-primary" type="submit">
                        {{
                            pending
                                ? 'Saving…'
                                : editing
                                  ? 'Save changes'
                                  : 'Create draft'
                        }}
                    </button>
                </div>
            </fieldset>
        </form>
    </section>
</template>
