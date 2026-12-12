<script setup>
import { computed, ref, watch, nextTick } from 'vue';
import SidebarBrand from './SidebarBrand.vue';
import SidebarGroup from './SidebarGroup.vue';
import SidebarUserMenu from './SidebarUserMenu.vue';
import AppIcon from '../ui/AppIcon.vue';
import UiButton from '../ui/UiButton.vue';
import { visibleStudioNavigation } from './studioNavigation.js';
import { useSidebarPreferences } from '../../composables/useSidebarPreferences.js';

const props = defineProps({
    agencyId: String,
    agencyName: String,
    logoUrl: String,
    role: String,
    userName: String,
    capabilities: { type: Array, default: () => [] },
    currentPath: String,
    mobileOpen: Boolean,
    working: Boolean,
    interactive: Boolean,
});
const emit = defineEmits(['close', 'navigate', 'switch-agency', 'logout']);
const sidebar = ref(null);
const closeButton = ref(null);
const preferences = useSidebarPreferences();
const compact = computed(() => preferences.collapsed.value && !props.mobileOpen);
const navigation = computed(() => visibleStudioNavigation(props.capabilities));

watch(() => props.mobileOpen, async open => {
    if (!open) return;
    await nextTick();
    closeButton.value?.focus();
});

function trapFocus(event) {
    if (!props.mobileOpen || event.key !== 'Tab') return;

    const controls = [...sidebar.value.querySelectorAll('button:not(:disabled),summary')]
        .filter(element => element.getClientRects().length);
    const first = controls[0];
    const last = controls.at(-1);

    if (event.shiftKey && document.activeElement === first) {
        event.preventDefault();
        last?.focus();
    } else if (!event.shiftKey && document.activeElement === last) {
        event.preventDefault();
        first?.focus();
    }
}

defineExpose({ collapsed: preferences.collapsed });
</script>
<template>
    <aside
        id="studio-sidebar"
        ref="sidebar"
        class="studio-sidebar"
        :class="{'studio-sidebar-compact':compact,'studio-sidebar-open':mobileOpen}"
        :role="mobileOpen?'dialog':undefined"
        :aria-modal="mobileOpen?'true':undefined"
        :aria-label="agencyName+' navigation'"
        @keydown.esc="emit('close')"
        @keydown="trapFocus"
    >
        <header class="studio-sidebar-top">
            <SidebarBrand :agency-id="agencyId" :name="agencyName" :role="role" :logo-url="logoUrl" :collapsed="compact"/>
            <UiButton
                variant="icon"
                ref="closeButton"
                type="button"
                class="studio-mobile-close"
                aria-label="Close navigation"
                @click="emit('close')"
            >
                <AppIcon name="close"/>
            </UiButton>
        </header>
        <UiButton
            variant="ghost"
            type="button"
            class="studio-sidebar-collapse"
            :aria-expanded="!compact"
            aria-controls="studio-sidebar-navigation"
            :aria-label="compact?'Expand sidebar':'Collapse sidebar'"
            :title="compact?'Expand sidebar':'Collapse sidebar'"
            @click="preferences.toggleCollapsed"
        >
            <AppIcon :name="compact?'panelOpen':'panelClose'"/>
            <span v-if="!compact">Collapse sidebar</span>
        </UiButton>
        <nav id="studio-sidebar-navigation" class="studio-sidebar-navigation" aria-label="Studio navigation">
            <SidebarGroup
                v-for="group in navigation"
                :key="group.label"
                :group="group"
                :expanded="preferences.expanded[group.label]"
                :collapsed="compact"
                :current-path="currentPath"
                :working="working||!interactive"
                @toggle="preferences.toggleGroup(group.label)"
                @navigate="emit('navigate',$event)"
            />
        </nav>
        <SidebarUserMenu
            :name="userName"
            :role="role"
            :collapsed="compact"
            :working="working"
            :interactive="interactive"
            @switch-agency="emit('switch-agency')"
            @logout="emit('logout')"
        />
    </aside>
</template>
