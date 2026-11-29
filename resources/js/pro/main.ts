import '../../css/pro.css';
import { createPinia } from 'pinia';
import { createApp } from 'vue';
import { createAppI18n } from '@shared/i18n';
import App from './App.vue';
import { router } from './router';

createApp(App).use(createPinia()).use(createAppI18n()).use(router).mount('#app');
