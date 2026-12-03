import { createApp } from 'vue';
import App from './App.vue';
import PlatformApp from './features/platform/PlatformApp.vue';

createApp(window.location.pathname.startsWith('/platform/') ? PlatformApp : App).mount('#app');
