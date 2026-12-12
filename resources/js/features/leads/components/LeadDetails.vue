<script setup>
import UiCard from '../../../components/ui/UiCard.vue';
import UiButton from '../../../components/ui/UiButton.vue';
import UiStatusBadge from '../../../components/ui/UiStatusBadge.vue';
import ListPagination from '../../../components/ui/ListPagination.vue';
import { amount, label, followStatus } from '../format.js';
defineProps({ data: Object, capabilities: Array });
const emit = defineEmits(['edit', 'action', 'convert', 'history','navigate']);
const can = (capabilities, permission) => capabilities.includes('leads.' + permission);
const whatsappHref = lead => {
    if (!lead?.phone || !/^\+[1-9][0-9]{6,14}$/.test(lead.phone)) return '';
    const message = `Hello ${lead.name}, following up about ${lead.event_name || 'your enquiry'}.`;
    return `https://wa.me/${lead.phone.slice(1)}?text=${encodeURIComponent(message)}`;
};
</script>

<template>
    <div v-if="data" class="workforce-split">
        <UiCard>
            <div class="workforce-toolbar"><h2>{{ data.lead.name }}</h2><UiStatusBadge>{{ label(data.lead.stage) }}<template v-if="data.lead.archived_at"> · Archived</template></UiStatusBadge></div>
            <strong>{{ amount(data.lead.estimated_value, data.lead.currency) }}</strong>
            <dl class="leads-overview">
                <div><dt>Phone</dt><dd>{{ data.lead.phone || '—' }}</dd></div>
                <div><dt>Email</dt><dd>{{ data.lead.email || '—' }}</dd></div>
                <div><dt>Event</dt><dd>{{ data.lead.event_name || '—' }} {{ data.lead.event_date }}</dd></div>
                <div><dt>Source</dt><dd>{{ data.lead.source_name || '—' }}</dd></div>
                <div><dt>Assigned member</dt><dd>{{ data.lead.assigned_name || 'Unassigned' }}</dd></div>
                <div><dt>Next follow-up</dt><dd>{{ data.lead.follow_date || '—' }}<template v-if="data.lead.follow_time"> · {{ data.lead.follow_time }}</template> · {{ followStatus(data.lead.follow_date, data.today) }}</dd></div>
                <div><dt>Created</dt><dd>{{ data.lead.created_at }}</dd></div>
                <div><dt>Last updated</dt><dd>{{ data.lead.updated_at }}</dd></div>
            </dl>
            <p class="leads-note">{{ data.lead.notes || 'No notes recorded.' }}</p>
            <p v-if="data.lead.outcome_reason">{{ data.lead.outcome_reason }}</p>
            <div class="admin-actions">
                <a v-if="data.lead.phone && /^\+?[0-9]{6,15}$/.test(data.lead.phone)" :href="'tel:' + data.lead.phone">Call</a>
                <a v-if="data.lead.email" :href="'mailto:' + encodeURIComponent(data.lead.email)">Email</a>
                <a v-if="whatsappHref(data.lead)" :href="whatsappHref(data.lead)" target="_blank" rel="noopener noreferrer">WhatsApp follow-up</a>
            </div>
            <p v-if="data.lead.phone && !data.lead.phone.startsWith('+')" class="workforce-muted">An explicit international phone number is required for WhatsApp.</p>
            <div v-if="!data.lead.archived_at" class="admin-actions leads-actions">
                <UiButton v-if="can(capabilities, 'update')" @click="emit('edit', data.lead)">Edit</UiButton>
                <UiButton v-if="can(capabilities, 'change-stage')" variant="secondary" @click="emit('action', 'stage', data.lead)">Change stage / outcome</UiButton>
                <UiButton v-if="can(capabilities, 'notes.create')" variant="secondary" @click="emit('action', 'note', data.lead)">Add note</UiButton>
                <UiButton v-if="can(capabilities, 'follow-ups.manage') && !data.lead.follow_id" variant="secondary" @click="emit('action', 'schedule', data.lead)">Schedule follow-up</UiButton>
                <UiButton v-if="!data.lead.client_id && capabilities.includes('clients.view') && can(capabilities, 'change-stage')" variant="secondary" @click="emit('convert', data.lead)">Convert to client</UiButton>
                <UiButton v-if="can(capabilities, 'archive')" variant="secondary" @click="emit('action', 'archive', data.lead)">Archive</UiButton>
            </div>
            <UiButton v-else-if="can(capabilities, 'restore')" @click="emit('action', 'restore', data.lead)">Restore</UiButton>
            <div class="admin-actions">
                <UiButton v-if="data.lead.client_id && capabilities.includes('clients.view')" variant="secondary" @click="emit('navigate','/clients/'+data.lead.client_id)">View client</UiButton>
                <UiButton v-if="!data.lead.archived_at&&capabilities.includes('quotations.create')" variant="secondary" @click="emit('navigate','/quotations/new?lead='+data.lead.id)">Create quotation</UiButton>
                <UiButton v-if="capabilities.includes('projects.view')" variant="secondary" @click="emit('navigate','/events?lead_id='+data.lead.id)">Associated Events</UiButton>
                <UiButton v-if="capabilities.includes('projects.create')" variant="secondary" @click="emit('navigate','/events?lead='+data.lead.id+'&new=1')">Create Event</UiButton>
            </div>
            <h3>Follow-up history</h3>
            <p v-if="!data.follow_ups.data.length" class="muted">No follow-ups on this page.</p>
            <ul v-else class="settings-list">
                <li v-for="follow in data.follow_ups.data" :key="follow.id">
                    <p>{{ follow.due_date }}<template v-if="follow.due_time"> · {{ follow.due_time }}</template> · {{ label(follow.status) }}</p><p class="leads-note">{{ follow.completion_note }}</p>
                    <div v-if="follow.status === 'active' && !data.lead.archived_at && can(capabilities, 'follow-ups.manage')" class="admin-actions">
                        <UiButton v-for="action in ['reschedule', 'complete', 'cancel']" :key="action" variant="secondary" @click="emit('action', action, data.lead, follow.id)">{{ label(action) }}</UiButton>
                    </div>
                </li>
            </ul>
            <ListPagination :meta="data.follow_ups" @page="emit('history', 'follow_page', $event)" />
        </UiCard>
        <UiCard><h3>Activity timeline</h3>
            <p v-if="!data.activities.data.length" class="muted">No activity on this page.</p>
            <ol v-else class="settings-list">
                <li v-for="activity in data.activities.data" :key="activity.id">
                    <strong>{{ label(activity.event) }}</strong><p>{{ activity.actor_name }} · {{ activity.created_at }}</p>
                    <p class="leads-note">{{ activity.message }}</p>
                </li>
            </ol>
            <ListPagination :meta="data.activities" @page="emit('history', 'page', $event)" />
        </UiCard>
    </div>
</template>
