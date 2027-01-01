<script setup>
import ShootRows from './ShootRows.vue';
import PackageFields from './PackageFields.vue';
import UiButton from '../../../components/ui/UiButton.vue';
import UiRepeatableFields from '../../../components/ui/UiRepeatableFields.vue';
import TextInput from '../../../components/ui/TextInput.vue';
import UiCard from '../../../components/ui/UiCard.vue';
import UiSectionHeader from '../../../components/ui/UiSectionHeader.vue';
import UiTextarea from '../../../components/ui/UiTextarea.vue';
const draft = defineModel({ required: true });
defineProps({ fields: { type: Object, default: () => ({}) }, canCreateClient:Boolean,conversion:Boolean,busy: Boolean, timezone: String,roles:Array });
defineEmits(['submit', 'dirty', 'new-client']);
</script>

<template>
    <form id="event-form" class="event-form" @submit.prevent="$emit('submit')" @input="$emit('dirty')">
        <UiCard>
            <UiSectionHeader title="Event" />
            <TextInput id="event-type" :error="fields.event_type?.[0]" v-model="draft.event_type" label="Event type" maxlength="150"/><TextInput id="event-title" v-model="draft.title" label="Event title" placeholder="e.g. Aarav & Diya wedding" required maxlength="200" :disabled="busy" :error="fields.title?.[0]" />
        </UiCard>
        <UiCard>
            <UiSectionHeader title="Client" />
            <slot name="client" /><UiButton v-if="canCreateClient" variant="secondary" @click="$emit('new-client')">New client</UiButton>
        </UiCard>
        <UiCard>
            <UiSectionHeader title="Booking" description="Save an incomplete draft, then add scheduling, crew and deliverables." />
            <TextInput id="event-location" v-model="draft.location" label="Primary venue" placeholder="Venue name and city" maxlength="500" :disabled="busy" :error="fields.location?.[0]" />
            <UiTextarea id="event-description" v-model="draft.description" label="Event description" rows="3" maxlength="5000" :disabled="busy" :error="fields.description?.[0]" />
        </UiCard>
        <UiCard><UiSectionHeader title="Shoots" description="Add complete times and venues for each scheduled activity."/><ShootRows :fields="fields" :roles="roles" v-model="draft.shoots" :timezone="timezone"/></UiCard>
        <UiCard v-if="!conversion"><UiSectionHeader title="Package and agreed pricing"/><label><input type="checkbox" v-model="draft.include_pricing"/> Add custom package pricing (Optional)</label><PackageFields :fields="fields" v-if="draft.include_pricing" v-model="draft.pricing"/></UiCard>
        <UiCard><UiSectionHeader title="Deliverables"/><UiRepeatableFields label="Deliverables" :items="draft.deliverables" @add="draft.deliverables.push({title:'',description:'',due_date:null})" @remove="draft.deliverables.splice($event,1)" @move="(i,d)=>draft.deliverables.splice(i+d,0,draft.deliverables.splice(i,1)[0])"><template #default="{item,index}"><TextInput :id="'draft-deliverable-'+index" v-model="item.title" :error="fields['deliverables.'+index+'.title']?.[0]" label="Deliverable title" required/><TextInput :id="'draft-deliverable-date-'+index" v-model="item.due_date" :error="fields['deliverables.'+index+'.due_date']?.[0]" label="Due date" type="date"/></template></UiRepeatableFields></UiCard>
        <UiCard><UiTextarea id="event-internal-notes" :error="fields.internal_notes?.[0]" v-model="draft.internal_notes" label="Internal notes" maxlength="5000"/><TextInput v-if="!conversion" id="event-lead-reference" :error="fields.lead_id?.[0]" v-model="draft.lead_id" label="Linked Lead identifier"/></UiCard>
        <p class="muted">Creating a draft does not reserve crew or record a payment.</p>
    </form>
</template>
