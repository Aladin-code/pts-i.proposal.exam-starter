import { createRouter, createWebHistory } from 'vue-router';
import { auth, initializeAuth } from './auth';
import { notice } from './notice';
import LoginView from './views/LoginView.vue';
import ProposalListView from './views/ProposalListView.vue';
import ProposalDetailView from './views/ProposalDetailView.vue';
import ProposalFormView from './views/ProposalFormView.vue';

export const router = createRouter({
    history: createWebHistory(),
    routes: [
        { path: '/login', name: 'login', component: LoginView },
        {
            path: '/proposals',
            name: 'proposals',
            component: ProposalListView,
            meta: { authenticated: true },
        },
        {
            path: '/proposals/new',
            name: 'proposal-create',
            component: ProposalFormView,
            meta: { authenticated: true },
        },
        {
            path: '/proposals/:id/edit',
            name: 'proposal-edit',
            component: ProposalFormView,
            meta: { authenticated: true },
        },
        {
            path: '/proposals/:id',
            name: 'proposal-detail',
            component: ProposalDetailView,
            meta: { authenticated: true },
        },
        { path: '/:pathMatch(.*)*', redirect: '/proposals' },
    ],
});

router.beforeEach(async (to) => {
    await initializeAuth();
    notice.value = '';
    if (to.meta.authenticated && !auth.user)
        return { name: 'login', query: { redirect: to.fullPath } };
    if (to.name === 'login' && auth.user) return { name: 'proposals' };
});
