import '../../css/client.css';
import { createApp } from 'vue';
import { createAppI18n } from '@shared/i18n';
import { registerServiceWorker } from '@shared/pwa';
import App from './App.vue';
import { router } from './router';

createApp(App).use(createAppI18n()).use(router).mount('#app');

// Niveau A du §12.2 : application installable, coquille et menu disponibles hors ligne.
registerServiceWorker('client', '/', import.meta.url);
