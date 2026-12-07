<script setup>
import { computed, defineAsyncComponent } from 'vue';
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
const props = defineProps({ page: String, agency: Object, api: Object, capabilities: Array });
const emit = defineEmits(['navigate']);
const isAttendance = path => path.startsWith('/crew/attendance');
const attendance = computed(() => isAttendance(props.page));
const available = computed(() => Object.entries(workforcePages).filter(([, item]) => props.capabilities.includes(item.permission)));
const tabs = computed(() => available.value.filter(([path]) => isAttendance(path) === attendance.value));
const other = computed(() => available.value.find(([path]) => isAttendance(path) !== attendance.value)?.[0]);
</script>

<template>
    <div class="workforce-shell">
        <header class="workforce-heading">
            <div><h2>{{ attendance ? 'Attendance' : 'Crew' }}</h2>
                <p>{{ attendance ? 'Office and venue check-ins, leave and holidays.' : 'Schedule shoots and manage crew availability.' }}</p>
            </div>
            <UiButton v-if="other" variant="secondary" @click="emit('navigate', other)">{{ attendance ? 'Crew' : 'Attendance' }}</UiButton>
        </header>
        <nav aria-label="Workspace tabs" class="workforce-tabs">
            <a v-for="[path, item] in tabs" :key="path" :href="path" :aria-current="page === path ? 'page' : undefined"
                @click.exact.prevent="emit('navigate', path)">{{ item.label }}</a>
        </nav>
        <component :is="pages[page]" :key="page" :page="page" :agency="agency" :api="api" :capabilities="capabilities"
            @navigate="emit('navigate', $event)" />
    </div>
</template>
