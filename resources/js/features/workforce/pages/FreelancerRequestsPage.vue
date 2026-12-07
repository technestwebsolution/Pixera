<script setup>
import UiCard from '../../../components/ui/UiCard.vue';
import WorkforceStatus from '../components/WorkforceStatus.vue';
import { useWorkforcePage } from '../useWorkforceRequest.js';
const props = defineProps({ agency: Object, api: Object });
const { data, error, loading } = useWorkforcePage(props, () => 'crew/requests');
</script>

<template>
    <UiCard>
        <div class="workforce-toolbar"><h3>Freelancer requests</h3><span>{{ data?.waiting_count ?? '—' }} waiting</span></div>
        <WorkforceStatus :loading="loading" :error="error" />
        <p v-if="data" class="workforce-muted">Assignment requests become available when Bookings can supply shoot slots and freelancer eligibility is confirmed.</p>
    </UiCard>
</template>
