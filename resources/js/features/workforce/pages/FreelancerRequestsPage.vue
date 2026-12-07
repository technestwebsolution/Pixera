<script setup>
import EmptyState from '../../../components/ui/EmptyState.vue';
import UiCard from '../../../components/ui/UiCard.vue';
import UiRequestState from '../../../components/ui/UiRequestState.vue';
import { useWorkforcePage } from '../useWorkforceRequest.js';
const props = defineProps({ agency: Object, api: Object });
const { data, error, loading } = useWorkforcePage(props, () => 'crew/requests');
</script>

<template>
    <UiCard>
        <div class="workforce-toolbar"><h3>Freelancer requests</h3><span v-if="data?.waiting_count != null">{{ data.waiting_count }} waiting</span></div>
        <UiRequestState :loading="loading" :error="error" />
        <EmptyState v-if="data" title="Assignment requests unavailable" description="Requests will appear when Bookings can supply shoot slots and freelancer eligibility is confirmed." icon="mail" />
    </UiCard>
</template>
