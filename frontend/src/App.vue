<script setup lang="ts">
import { ref, watch } from 'vue';
import { RouterLink, RouterView, useRoute, useRouter } from 'vue-router';
import { auth, signOut } from './auth';
import { errorMessage } from './api';
import { roleLabels } from './display';
import { notice } from './notice';

const route = useRoute();
const router = useRouter();
const signingOut = ref(false);
const logoutError = ref('');

watch(
    () => auth.user,
    (user) => {
        if (!user && auth.ready && route.meta.authenticated) {
            void router.replace({
                name: 'login',
                query: { redirect: route.fullPath },
            });
        }
    },
);

async function logout(): Promise<void> {
    signingOut.value = true;
    logoutError.value = '';
    try {
        await signOut();
        await router.replace({ name: 'login' });
    } catch (error) {
        logoutError.value = errorMessage(error);
    } finally {
        signingOut.value = false;
    }
}
</script>

<template>
    <div v-if="!auth.ready" class="app-loading" role="status">
        Opening proposal review…
    </div>
    <template v-else>
        <header v-if="auth.user" class="app-header">
            <div class="header-inner">
                <RouterLink class="brand" to="/proposals">
                    Proposal review
                    <span>PCHRD</span>
                </RouterLink>
                <div class="account">
                    <div class="account-info">
                        <strong>{{ auth.user.name }}</strong>
                        <span>
                            {{ roleLabels[auth.user.role] }} ·
                            {{ auth.user.division }}
                        </span>
                    </div>
                    <button
                        class="button button-small"
                        :disabled="signingOut"
                        @click="logout"
                    >
                        {{ signingOut ? 'Signing out…' : 'Sign out' }}
                    </button>
                </div>
            </div>
        </header>
        <main :class="auth.user ? 'workspace' : 'login-shell'">
            <div
                v-if="logoutError && auth.user"
                class="error-banner"
                role="alert"
            >
                {{ logoutError }}
            </div>
            <div v-if="notice" class="notice" role="status">
                <span>{{ notice }}</span>
                <button class="text-button" @click="notice = ''">
                    Dismiss
                </button>
            </div>
            <RouterView :key="route.fullPath" />
        </main>
    </template>
</template>
