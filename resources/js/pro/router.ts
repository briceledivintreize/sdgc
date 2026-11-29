import { createRouter, createWebHistory } from 'vue-router';

export const router = createRouter({
    history: createWebHistory('/pro/'),
    routes: [
        { path: '/', name: 'home', component: () => import('./pages/HomePage.vue') },
        { path: '/:pathMatch(.*)*', redirect: '/' },
    ],
});
