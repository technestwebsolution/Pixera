<script setup>
import {ref} from 'vue';
import ClientPicker from '../../clients/components/ClientPicker.vue';
import NewClientDrawer from '../../clients/components/NewClientDrawer.vue';
import { canCreateClient } from '../../clients/clientConversion.js';
import UiButton from '../../../components/ui/UiButton.vue';
import TextInput from '../../../components/ui/TextInput.vue';
const props=defineProps({
        definition:Object,
        api:Object,
        agency:String,
        capabilities:Array,
        clientId:String,
        leadId:String,
        contact:Object,
        clientSuggestion:Object,
        quoteErrors:{type:Object,default:()=>({})}
    });
const emit=defineEmits(['client','dirty']);
const choice = ref({ client_id: props.clientId || '' });
const drawer = ref(false);
function created(client) {
    choice.value = { client_id: client.id };
    emit('client', client.id);
    emit('dirty', true);
    drawer.value = false;
}
</script>
<template>
<div class="settings-form">
    <TextInput id="quote-title" :error="quoteErrors['definition.title']?.[0]" label="Quotation title" v-model="definition.title" maxlength="180" required/>
    <ClientPicker v-if="capabilities.includes('clients.view')" :api="api" :agency="agency" :selected-client="contact" :can-create="false" context-message="Select a client or keep the linked lead. Saving a quotation won’t create a client." :model-value="choice" @update:model-value="choice=$event;emit('client',$event.client_id)"/>
    <p v-if="contact">
        Selected contact:
        {{contact.name}}
        ·
        {{contact.phone}}
        {{contact.email}}
    </p>
    <UiButton v-if="canCreateClient(capabilities)" variant="secondary" @click="drawer=true">
        Create new client
    </UiButton>
    <p v-if="!capabilities.includes('clients.view')" class="workforce-muted">Client selection requires Clients view permission. An authorized Lead can be used through its Create quotation action.</p><p v-if="leadId">
        Associated lead:
        {{leadId}}
        . Creating a quotation does not convert it.
    </p>
    <TextInput id="quote-event" :error="quoteErrors['definition.event_name']?.[0]" label="Event name / type" v-model="definition.event_name" maxlength="180"/>
    <div class="client-form-pair">
        <TextInput id="quote-event-date" :error="quoteErrors['definition.event_date']?.[0]" label="Event date" v-model="definition.event_date" type="date"/>
        <TextInput id="quote-issue-date" :error="quoteErrors['definition.issue_date']?.[0]" label="Issue date" v-model="definition.issue_date" type="date" required/>
    </div>
    <TextInput id="quote-validity" :error="quoteErrors['definition.valid_until']?.[0]" label="Valid until" v-model="definition.valid_until" type="date"/>
    <TextInput id="quote-location" :error="quoteErrors['definition.location']?.[0]" label="Event location" v-model="definition.location" maxlength="250"/>
    <NewClientDrawer v-if="drawer" :api="api" :agency="agency" :lead-id="leadId" :suggestion="clientSuggestion"
        @close="drawer=false" @created="created" />
</div>
</template>

