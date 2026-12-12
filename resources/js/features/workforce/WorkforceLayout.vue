<script setup>
import { computed, defineAsyncComponent } from 'vue';
import UiPageLink from '../../components/ui/UiPageLink.vue';
import UiCard from '../../components/ui/UiCard.vue';
import EmptyState from '../../components/ui/EmptyState.vue';
import UiButton from '../../components/ui/UiButton.vue';
import { workforcePages } from './routes.js';

const schedule = defineAsyncComponent(() => import('./pages/SchedulePage.vue'));
const pages = {
    '/crew': schedule,
    '/crew/one-day': schedule,
    '/crew/freelancer-requests': defineAsyncComponent(() => import('./pages/FreelancerRequestsPage.vue')),
    '/crew/attendance': defineAsyncComponent(() => import('./pages/AttendanceTodayPage.vue')),
    '/crew/attendance/month': defineAsyncComponent(() => import('./pages/AttendanceMonthPage.vue')),
    '/crew/attendance/leave': defineAsyncComponent(() => import('./pages/LeavePage.vue')),
    '/crew/attendance/holidays': defineAsyncComponent(() => import('./pages/HolidaysPage.vue')),
};
const props = defineProps({ page: String, agency: Object, api: Object, capabilities: Array, enabled: { type: Boolean, default: true } });
const emit = defineEmits(['navigate']);
const isAttendance = path => path.startsWith('/crew/attendance');
const attendance = computed(() => isAttendance(props.page));
const available = computed(() => Object.entries(workforcePages).filter(([, item]) => !props.enabled || props.capabilities.includes(item.permission)));
const tabs = computed(() => available.value.filter(([path]) => isAttendance(path) === attendance.value));
const other = computed(() => {
    const target = attendance.value ? '/crew' : '/crew/attendance';
    return available.value.some(([path]) => path === target) ? target : null;
});
</script>

<template>
    <div class="workforce-shell">
        <header class="workforce-heading">
            <p>{{ attendance ? 'Office and venue check-ins, leave and holidays.' : 'Schedule shoots and manage crew availability.' }}</p>
            <UiButton v-if="other" variant="secondary" @click="emit('navigate', other)">{{ attendance ? 'Back to Crew' : 'Attendance' }}</UiButton>
        </header>
        <nav aria-label="Workspace tabs" class="workforce-tabs">
            <UiPageLink v-for="[path, item] in tabs" :key="path" :href="path" :active="page === path"
                @navigate="emit('navigate', $event)">{{ item.label }}</UiPageLink>
        </nav>
        <UiCard v-if="!enabled">
            <EmptyState title="Crew and Attendance are awaiting activation"
                description="Your agency workspace is selected. Scheduling and attendance data will be available after the local runtime and role permissions are approved."
                icon="calendar" />
        </UiCard>
        <component v-else :is="pages[page]" :key="page" :page="page" :agency="agency" :api="api" :capabilities="capabilities"
            @navigate="emit('navigate', $event)" />
    </div>
</template>
