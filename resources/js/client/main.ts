import '../../css/client.css';
import { createApp } from 'vue';
import { createAppI18n } from '@shared/i18n';
import App from './App.vue';
import { router } from './router';

createApp(App).use(createAppI18n()).use(router).mount('#app');
