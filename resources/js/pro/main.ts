import '../../css/pro.css';
import { createPinia } from 'pinia';
import { createApp } from 'vue';
import { createAppI18n } from '@shared/i18n';
import { registerServiceWorker } from '@shared/pwa';
import App from './App.vue';
import en from './locales/en';
import fr from './locales/fr';
import { router } from './router';

createApp(App)
    .use(createPinia())
    .use(createAppI18n({ fr: { pro: fr }, en: { pro: en } }))
    .use(router)
    .mount('#app');

// Niveau A du §12.2 : application installable ; aucune donnée mise en cache (R152).
registerServiceWorker('pro', '/pro/', import.meta.url);
