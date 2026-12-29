<script setup lang="ts">
import { ref } from 'vue';
import { useRoute, useRouter } from 'vue-router';
import { auth, signIn } from '../auth';
import { errorMessage, fieldErrors } from '../api';
import type { FieldErrors } from '../types';

const router = useRouter();
const route = useRoute();
const email = ref('proponent@example.test');
const password = ref('');
const pending = ref(false);
const error = ref('');
const errors = ref<FieldErrors>({});

async function submit(): Promise<void> {
    pending.value = true;
    error.value = '';
    errors.value = {};
    auth.error = '';
    try {
        await signIn(email.value, password.value);
        const redirect = route.query.redirect;
        await router.replace(
            typeof redirect === 'string' && redirect.startsWith('/proposals')
                ? redirect
                : '/proposals',
        );
    } catch (failure) {
        error.value = errorMessage(failure);
        errors.value = fieldErrors(failure);
    } finally {
        pending.value = false;
    }
}
</script>

<template>
    <section class="login-card">
        <p class="eyebrow">PCHRD</p>
        <h1>Proposal review</h1>
        <p class="login-intro">
            Sign in to manage and evaluate research proposals.
        </p>
        <div v-if="error || auth.error" class="error-banner" role="alert">
            {{ error || auth.error }}
        </div>
        <form @submit.prevent="submit">
            <fieldset :disabled="pending">
                <div class="field">
                    <label for="email">Email address</label>
                    <input
                        id="email"
                        v-model="email"
                        type="email"
                        autocomplete="username"
                        required
                        :aria-invalid="Boolean(errors.email)"
                    />
                    <p v-if="errors.email" class="field-error">
                        {{ errors.email[0] }}
                    </p>
                </div>
                <div class="field">
                    <label for="password">Password</label>
                    <input
                        id="password"
                        v-model="password"
                        type="password"
                        autocomplete="current-password"
                        required
                        :aria-invalid="Boolean(errors.password)"
                    />
                    <p v-if="errors.password" class="field-error">
                        {{ errors.password[0] }}
                    </p>
                </div>
                <button class="button button-primary button-full" type="submit">
                    {{ pending ? 'Signing in…' : 'Sign in' }}
                </button>
            </fieldset>
        </form>
        <details class="test-accounts">
            <summary>Seeded test accounts</summary>
            <p>
                All accounts use the password
                <code>password</code>
                .
            </p>
            <dl>
                <dt>Proponent</dt>
                <dd>
                    <code>proponent@example.test</code>
                    <code>proponent2@example.test</code>
                </dd>
                <dt>Division Chief</dt>
                <dd>
                    <code>chief@example.test</code>
                    <code>chief2@example.test</code>
                </dd>
                <dt>Senior Officer</dt>
                <dd>
                    <code>senior@example.test</code>
                    <code>senior2@example.test</code>
                </dd>
                <dt>Project Manager</dt>
                <dd>
                    <code>pm@example.test</code>
                    <code>pm2@example.test</code>
                </dd>
            </dl>
            <p>
                Accounts ending in
                <code>2</code>
                belong to RDMD. The others belong to RICUD.
            </p>
        </details>
    </section>
</template>
