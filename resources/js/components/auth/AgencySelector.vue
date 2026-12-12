<script setup>
import { ref, watch } from 'vue';
import UiButton from '../ui/UiButton.vue';
import LoadingIndicator from '../ui/LoadingIndicator.vue';
import EmptyState from '../ui/EmptyState.vue';
import AppIcon from '../ui/AppIcon.vue';
const props = defineProps({ agencies: { type: Array, default: () => [] }, loading: Boolean, error: { type: String, default: '' } });
const emit = defineEmits(['continue']);
const selected = ref(null);
watch(() => props.agencies, () => { selected.value = null; });
watch(() => [props.loading, props.error], () => { selected.value = null; });
function continueSelection() {
    if (!props.loading && !props.error && props.agencies.some(agency => agency.id === selected.value)) emit('continue', selected.value);
}
const initials = name => name.trim().split(/\s+/).slice(0, 2).map(word => word[0]).join('').toUpperCase();
</script>

<template>
    <section class="agency-selector" aria-labelledby="agency-heading" :aria-busy="loading || undefined"><p class="eyebrow text-brand">YOUR WORKSPACE</p><h1 id="agency-heading">Choose your studio</h1><p class="muted">Select a workspace to continue. Selection alone does not grant access.</p>
        <p v-if="loading" class="state-message" role="status"><LoadingIndicator /> Loading workspaces…</p>
        <p v-else-if="error" class="error-callout" role="alert">{{ error }}</p>
        <EmptyState v-else-if="!agencies.length" title="No studios available" description="No active studio membership is available. Contact your studio administrator." icon="people" />
        <fieldset v-else class="agency-list"><legend class="sr-only">Available studios</legend><label v-for="agency in agencies" :key="agency.id" class="agency-option" :class="{ selected: selected === agency.id }"><input v-model="selected" type="radio" name="agency" :value="agency.id" /><span class="agency-avatar">{{ initials(agency.name) }}</span><span class="agency-details"><strong>{{ agency.name }}</strong><span>{{ agency.membership }}</span><span v-if="agency.tenant">Studio: {{agency.tenant.status.replaceAll('_',' ')}}</span></span><span class="agency-radio"><AppIcon v-if="selected === agency.id" name="check" /></span></label></fieldset>
        <UiButton class="w-full" :loading="loading" :disabled="!selected || !!error || !agencies.length" @click="continueSelection">Continue<AppIcon name="arrow" /></UiButton>
    </section>
</template>
