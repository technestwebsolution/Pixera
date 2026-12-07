<script setup>
import { computed, reactive, watch } from 'vue';
import TextInput from '../../../components/ui/TextInput.vue';
import UiSelect from '../../../components/ui/UiSelect.vue';
import UiTextarea from '../../../components/ui/UiTextarea.vue';
import UiButton from '../../../components/ui/UiButton.vue';

const props = defineProps({ initial: Object, options: Object, fields: Object, busy: Boolean, editableAssignment: Boolean, canFollow: Boolean });
const emit = defineEmits(['submit', 'dirty', 'lookup']);
const keys = ['name', 'phone', 'email', 'event_name', 'event_date', 'estimated_value', 'currency', 'source_id', 'assigned_membership_id', 'notes', 'follow_up_date'];
const form = reactive(Object.fromEntries(keys.map(key => [key, props.initial?.[key] ?? (key === 'currency' ? props.options?.profile?.currency : '') ?? ''])));
const original = JSON.stringify(form);
const dirty = computed(() => JSON.stringify(form) !== original);
watch(dirty, value => emit('dirty', value));
function submit() {
    const input = Object.fromEntries(keys.filter(key => key !== 'follow_up_date' || !props.initial?.id)
        .map(key => [key, form[key] || null]));
    if (!props.editableAssignment) delete input.assigned_membership_id;
    if (!props.canFollow || props.initial?.id) delete input.follow_up_date;
    emit('submit', input);
}
</script>

<template>
    <form id="lead-form" class="settings-form" @submit.prevent="submit">
        <fieldset :disabled="busy" class="settings-form">
            <h3>Contact information</h3>
            <TextInput id="lead-name" label="Full name" v-model="form.name" required maxlength="160" :error="fields?.name?.[0]" />
            <div class="admin-grid">
                <TextInput id="lead-phone" label="Phone number" type="tel" v-model="form.phone" maxlength="32" :error="fields?.phone?.[0]" />
                <TextInput id="lead-email" label="Email address" type="email" v-model="form.email" maxlength="254" :error="fields?.email?.[0]" />
            </div>
            <p v-if="!form.phone && !form.email" class="workforce-muted">No contact method is recorded. You can add one later.</p>
            <h3>Event information</h3>
            <TextInput id="lead-event" label="Event name" v-model="form.event_name" maxlength="200" :error="fields?.event_name?.[0]" />
            <TextInput id="lead-event-date" label="Event date" type="date" v-model="form.event_date" :error="fields?.event_date?.[0]" />
            <div class="admin-grid">
                <TextInput id="lead-value" label="Estimated value" inputmode="decimal" v-model="form.estimated_value" :error="fields?.estimated_value?.[0]" />
                <UiSelect id="lead-currency" label="Currency" v-model="form.currency" :error="fields?.currency?.[0]">
                    <option value="">Select currency</option><option v-for="currency in options?.currencies" :key="currency" :value="currency">{{ currency }}</option>
                </UiSelect>
            </div>
            <p v-if="!options?.profile?.currency" class="workforce-muted">Choose a currency explicitly when recording an estimated value.</p>
            <UiSelect id="lead-source" label="Lead source" v-model="form.source_id" :error="fields?.source_id?.[0]">
                <option value="">Not selected</option>
                <option v-if="initial?.source_id && !options?.sources?.data.some(row => row.id === initial.source_id)" :value="initial.source_id">{{ initial.source_name }} (historical)</option>
                <option v-for="source in options?.sources?.data" :key="source.id" :value="source.id">{{ source.name }}</option>
            </UiSelect>
            <p v-if="!options?.sources?.total">No active lead sources. Manage them in Settings → Lists.</p>
            <h3>Follow-up and assignment</h3>
            <TextInput v-if="!initial?.id && canFollow" id="lead-follow" label="Next follow-up" type="date" v-model="form.follow_up_date" :error="fields?.follow_up_date?.[0]" />
            <UiSelect v-if="editableAssignment" id="lead-member" label="Assigned member" v-model="form.assigned_membership_id" :error="fields?.assigned_membership_id?.[0]">
                <option value="">Unassigned</option>
                <option v-if="initial?.assigned_membership_id && !options?.members?.data.some(row => row.id === initial.assigned_membership_id)" :value="initial.assigned_membership_id">{{ initial.assigned_name }} (historical)</option>
                <option v-for="member in options?.members?.data" :key="member.id" :value="member.id">{{ member.name }}</option>
            </UiSelect>
            <div v-if="options?.members?.last_page > 1 || options?.sources?.last_page > 1" class="admin-actions">
                <UiButton variant="secondary" :disabled="options.members.current_page <= 1" @click="emit('lookup', options.members.current_page - 1)">Previous options</UiButton>
                <UiButton variant="secondary" :disabled="options.members.current_page >= Math.max(options.members.last_page, options.sources?.last_page || 1)" @click="emit('lookup', options.members.current_page + 1)">More options</UiButton>
            </div>
            <UiTextarea id="lead-notes" label="Notes" v-model="form.notes" maxlength="10000" :error="fields?.notes?.[0]" />
        </fieldset>
    </form>
</template>
