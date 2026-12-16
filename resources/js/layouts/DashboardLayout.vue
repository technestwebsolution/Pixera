<script setup>
import { ref, watch, onMounted, onBeforeUnmount, nextTick } from 'vue';
import AppSidebar from '../components/layout/AppSidebar.vue';
import AppIcon from '../components/ui/AppIcon.vue';
import UiButton from '../components/ui/UiButton.vue';
import UiPageHeader from '../components/ui/UiPageHeader.vue';

const props = defineProps({
    agencyId: String,
    agencyName: { type: String, default: 'No studio selected' },
    agencyLogo: String,
    roles: { type: Array, default: () => [] },
    userLabel: { type: String, default: 'No signed-in user' },
    capabilities: { type: Array, default: () => [] },
    currentPath: { type: String, default: '/dashboard' },
    title: { type: String, default: 'Dashboard' },
    hidePageHeading: Boolean,
    canGoBack: Boolean,
    interactive: Boolean,
    working: Boolean,
});
const emit = defineEmits(['logout', 'navigate', 'back']);
const mobileOpen = ref(false);
const sidebar = ref(null);
const menuButton = ref(null);
let media;

function close() {
    mobileOpen.value = false;
}

function navigate(path) {
    close();
    emit('navigate', path);
}

function desktopChange(event) {
    if (event.matches) close();
}

watch(mobileOpen, async (open, previous) => {
    document.body.classList.toggle('studio-drawer-open', open);
    if (previous && !open) {
        await nextTick();
        menuButton.value?.focus();
    }
});

onMounted(() => {
    media = window.matchMedia('(min-width: 901px)');
    media.addEventListener('change', desktopChange);
});

onBeforeUnmount(() => {
    media?.removeEventListener('change', desktopChange);
    document.body.classList.remove('studio-drawer-open');
});
</script>
<template>
    <div class="studio-shell" :class="{'studio-shell-compact':sidebar?.collapsed}">
        <button v-if="mobileOpen" type="button" class="studio-sidebar-overlay" aria-label="Close navigation" @click="close"/>
        <AppSidebar
            ref="sidebar"
            :agency-id="agencyId"
            :agency-name="agencyName"
            :logo-url="agencyLogo"
            :role="roles.join(' · ')"
            :user-name="userLabel"
            :capabilities="capabilities"
            :current-path="currentPath"
            :mobile-open="mobileOpen"
            :working="working"
            :interactive="interactive"
            @close="close"
            @navigate="navigate"
            @logout="emit('logout')"
        />
        <div class="studio-main" :inert="mobileOpen||undefined">
            <header class="studio-mobile-header">
                <UiButton
                    ref="menuButton"
                    variant="icon"
                    class="studio-icon-button"
                    aria-label="Open navigation"
                    :aria-expanded="mobileOpen"
                    aria-controls="studio-sidebar"
                    @click="mobileOpen=true"
                >
                    <AppIcon name="menu"/>
                </UiButton>
                <span>{{agencyName}}</span>
            </header>
            <div v-if="currentPath !== '/dashboard' && !hidePageHeading || canGoBack" class="studio-page-heading studio-route-heading">
                <UiButton variant="outline" class="studio-back" :disabled="working || !canGoBack" @click="emit('back')">
                    <AppIcon name="back" />Back
                </UiButton>
                <UiPageHeader v-if="currentPath !== '/dashboard' && !hidePageHeading" :eyebrow="agencyName" :title="title" />
            </div>
            <main id="studio-main-content" class="studio-content">
                <slot/>
            </main>
        </div>
    </div>
</template>
