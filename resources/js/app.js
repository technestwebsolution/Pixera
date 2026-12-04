import { createApp, defineAsyncComponent } from 'vue';
import App from './App.vue';
const PlatformApp = defineAsyncComponent(() => import('./features/platform/PlatformApp.vue'));

createApp(window.location.pathname.startsWith('/platform/') ? PlatformApp : App).mount('#app');
