import { createRouter, createWebHistory } from 'vue-router';

// Les pages sont chargées à la demande pour garder un premier chargement léger (cahier §16.2, §18).
// Le jeton du QR reste dans l'URL : il identifie le panier de la table (R70). L'établissement
// et la table, eux, viennent toujours de la session client côté serveur.
export const router = createRouter({
    history: createWebHistory(),
    routes: [
        { path: '/q', name: 'home', component: () => import('./pages/HomePage.vue') },
        { path: '/q/:token', name: 'qr', component: () => import('./pages/QrLandingPage.vue') },
        { path: '/q/:token/menu', name: 'menu', component: () => import('./pages/TableMenuPage.vue') },
        { path: '/q/:token/panier', name: 'cart', component: () => import('./pages/CartPage.vue') },
        { path: '/q/:token/commandes', name: 'my-orders', component: () => import('./pages/MyOrdersPage.vue') },
        { path: '/o/:trackingToken', name: 'tracking', component: () => import('./pages/TrackingPage.vue') },
        // docs/16 : diagnostic du prototype réseau Edge, à ouvrir sur chaque téléphone.
        {
            path: '/diagnostic-reseau',
            name: 'diagnostic',
            component: () => import('./pages/NetworkDiagnosticPage.vue'),
        },
    ],
});
