import { createRouter, createWebHistory } from 'vue-router';

// Les pages sont chargées à la demande pour garder un premier chargement léger (cahier §16.2, §18).
export const router = createRouter({
    history: createWebHistory(),
    routes: [
        { path: '/q/:token', name: 'qr', component: () => import('./pages/QrLandingPage.vue') },
        { path: '/o/:trackingToken', name: 'tracking', component: () => import('./pages/TrackingPage.vue') },
    ],
});
