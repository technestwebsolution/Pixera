<script setup>
import { ref, useTemplateRef, watch, nextTick, onBeforeUnmount } from 'vue';
import PixeraBrand from '../components/layout/PixeraBrand.vue';
import NavigationItem from '../components/layout/NavigationItem.vue';
import AppIcon from '../components/ui/AppIcon.vue';
import UiButton from '../components/ui/UiButton.vue';
defineEmits(['logout', 'switch-agency', 'navigate']);
defineProps({ capabilities: { type: Array, default: () => [] }, currentPath: { type: String, default: '/dashboard' }, interactive: Boolean, working: Boolean, title: { type: String, default: 'Overview' }, agencyName: { type: String, default: 'No studio selected' }, userLabel: { type: String, default: 'No signed-in user' } });
const open = ref(false);
const menu = useTemplateRef('menu');
const close = useTemplateRef('close');
const destinations = { Overview:['/dashboard','dashboard.view'], Employees:['/employees','employees.view'], 'Roles and permissions':['/roles','roles.view'], Settings:['/settings/agency','agency.settings.view'] };
const navigation = [['Overview','grid'],['CRM','people'],['Bookings','folder'],['Calendar','calendar'],['Clients','people'],['Employees','people'],['Roles and permissions','people'],['Finance','chart'],['Galleries','camera'],['Album selections','folder'],['Reports','chart'],['Settings','settings']];
function onEscape(event) { if (event.key === 'Escape' && open.value) open.value = false; }
watch(open, async value => { await nextTick(); (value ? close.value : menu.value)?.focus(); });
window.addEventListener('keydown', onEscape);
onBeforeUnmount(() => window.removeEventListener('keydown', onEscape));
</script>

<template>
    <div class="dashboard"><button v-if="open" class="sidebar-overlay" aria-label="Close navigation" @click="open = false"></button><aside id="studio-navigation" class="sidebar" :class="{ 'sidebar-open': open }"><div class="sidebar-brand"><PixeraBrand light /><button ref="close" class="icon-button mobile-menu" aria-label="Close navigation" @click="open = false"><AppIcon name="close" /></button></div><p class="nav-label">WORKSPACE</p><nav aria-label="Studio navigation"><template v-for="[label, icon] in navigation" :key="label"><NavigationItem v-if="!destinations[label] || !interactive || capabilities.includes(destinations[label][1])" :label="label" :icon="icon" :available="interactive && !!destinations[label] && capabilities.includes(destinations[label][1])" :active="interactive && (destinations[label]?.[0] === currentPath || currentPath.startsWith((destinations[label]?.[0] || 'unavailable') + '/'))" @click="open = false; $emit('navigate', destinations[label]?.[0])" /></template></nav><div class="sidebar-bottom"><span class="agency-avatar small">P</span><div><strong>Space to create.</strong><p>Your studio, in focus.</p></div></div></aside>
        <div class="dashboard-main" :inert="open || undefined"><header class="dashboard-header"><div class="header-title"><button ref="menu" class="icon-button mobile-menu" aria-label="Open navigation" :aria-expanded="open" aria-controls="studio-navigation" @click="open = true"><AppIcon name="menu" /></button><h1>{{ title }}</h1></div><div class="header-context"><span class="context-agency">{{ agencyName }}</span><button class="icon-button" aria-label="Notifications unavailable" disabled><AppIcon name="bell" /></button><span class="profile-chip" :aria-label="userLabel">{{ userLabel.slice(0, 1).toUpperCase() }}</span><span class="profile-name">{{ userLabel }}</span><details v-if="interactive" class="account-menu"><summary>Account</summary><div><p>{{ userLabel }}</p><UiButton variant="secondary" :disabled="working" @click="$emit('switch-agency')">Change studio</UiButton><UiButton :loading="working" @click="$emit('logout')">Sign out</UiButton></div></details></div></header><main class="dashboard-content"><slot /></main></div>
    </div>
</template>
