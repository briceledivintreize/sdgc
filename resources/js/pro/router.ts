import { createRouter, createWebHistory } from 'vue-router';
import { useAuthStore } from './stores/auth';

declare module 'vue-router' {
    interface RouteMeta {
        /** Page accessible sans être connecté. */
        public?: boolean;
        /** Page réservée aux visiteurs non connectés (connexion, inscription). */
        guestOnly?: boolean;
    }
}

export const router = createRouter({
    history: createWebHistory('/pro/'),
    routes: [
        {
            path: '/connexion',
            name: 'login',
            component: () => import('./pages/LoginPage.vue'),
            meta: { public: true, guestOnly: true },
        },
        {
            path: '/inscription',
            name: 'register',
            component: () => import('./pages/RegisterPage.vue'),
            meta: { public: true, guestOnly: true },
        },
        {
            path: '/invitations/:token',
            name: 'invitation',
            component: () => import('./pages/InvitationPage.vue'),
            meta: { public: true },
        },
        { path: '/', name: 'establishments', component: () => import('./pages/EstablishmentsPage.vue') },
        {
            path: '/etablissements/nouveau',
            name: 'establishments.create',
            component: () => import('./pages/CreateEstablishmentPage.vue'),
        },
        {
            path: '/etablissements/:id',
            component: () => import('./pages/establishment/EstablishmentLayout.vue'),
            children: [
                {
                    path: '',
                    name: 'establishment.overview',
                    component: () => import('./pages/establishment/OverviewPage.vue'),
                },
                {
                    path: 'salle',
                    name: 'establishment.floor',
                    component: () => import('./pages/establishment/FloorPage.vue'),
                },
                {
                    path: 'menu',
                    name: 'establishment.menu',
                    component: () => import('./pages/establishment/MenuPage.vue'),
                },
                {
                    path: 'menu/reglages',
                    name: 'establishment.menu.settings',
                    component: () => import('./pages/establishment/MenuSettingsPage.vue'),
                },
                {
                    path: 'menu/produits/:productId',
                    name: 'establishment.menu.product',
                    component: () => import('./pages/establishment/ProductEditorPage.vue'),
                },
                {
                    path: 'commandes',
                    name: 'establishment.orders',
                    component: () => import('./pages/establishment/OrderBoardPage.vue'),
                },
                {
                    path: 'commandes/historique',
                    name: 'establishment.orders.history',
                    component: () => import('./pages/establishment/OrdersPage.vue'),
                },
                {
                    path: 'service',
                    name: 'establishment.service',
                    component: () => import('./pages/establishment/ServicePage.vue'),
                },
                {
                    path: 'caisse',
                    name: 'establishment.cashier',
                    component: () => import('./pages/establishment/CashierPage.vue'),
                },
                {
                    path: 'rapports',
                    name: 'establishment.reports',
                    component: () => import('./pages/establishment/ReportsPage.vue'),
                },
                {
                    path: 'messages',
                    name: 'establishment.messages',
                    component: () => import('./pages/establishment/MessagesPage.vue'),
                },
                {
                    path: 'stocks',
                    name: 'establishment.stocks',
                    component: () => import('./pages/establishment/StocksPage.vue'),
                },
                {
                    path: 'postes',
                    name: 'establishment.stations',
                    component: () => import('./pages/establishment/StationsPage.vue'),
                },
                {
                    path: 'postes/:stationId',
                    name: 'establishment.kds',
                    component: () => import('./pages/establishment/KdsPage.vue'),
                },
                {
                    path: 'equipe',
                    name: 'establishment.team',
                    component: () => import('./pages/establishment/TeamPage.vue'),
                },
                {
                    path: 'roles',
                    name: 'establishment.roles',
                    component: () => import('./pages/establishment/RolesPage.vue'),
                },
                {
                    path: 'journal',
                    name: 'establishment.audit',
                    component: () => import('./pages/establishment/AuditPage.vue'),
                },
            ],
        },
        { path: '/:pathMatch(.*)*', redirect: '/' },
    ],
});

router.beforeEach(async (to) => {
    const auth = useAuthStore();
    if (!auth.loaded) await auth.fetchMe().catch(() => null);

    if (!to.meta.public && !auth.user) {
        return { name: 'login', query: { redirect: to.fullPath } };
    }
    if (to.meta.guestOnly && auth.user) {
        return { name: 'establishments' };
    }
    return true;
});
