<script setup>
import {ref} from 'vue';
import ClientPicker from '../../clients/components/ClientPicker.vue';
import ClientForm from '../../clients/components/ClientForm.vue';
import UiDrawer from '../../../components/ui/UiDrawer.vue';
import UiButton from '../../../components/ui/UiButton.vue';
import UiRequestState from '../../../components/ui/UiRequestState.vue';
import TextInput from '../../../components/ui/TextInput.vue';
import UiSelect from '../../../components/ui/UiSelect.vue';
import {leadRequestKey} from '../../leads/format.js';
const props=defineProps({
        definition:Object,
        api:Object,
        agency:String,
        capabilities:Array,
        clientId:String,
        leadId:String,
        contact:Object,
        clientSuggestion:Object,
        currencies:Array,
        quoteErrors:{type:Object,default:()=>({})}
    });
const emit=defineEmits(['client','dirty']);
const choice=ref({client_id:props.clientId||''}),drawer=ref(false),busy=ref(false),error=ref(''),fields=ref({}),dirty=ref(false);
let key;
function open(){
    key=leadRequestKey();
    drawer.value=true;
    dirty.value=false;
}
function close(){
    if(busy.value||(dirty.value&&!window.confirm('Discard unsaved client changes?')))return;
    drawer.value=false;
}
async function save(input){
    if(busy.value)return;
    busy.value=true;
    try{
        const query=new URLSearchParams(Object.fromEntries(['phone','email'].filter(k=>input[k]).map(k=>[k,k==='email'?input[k].toLowerCase():input[k].replace(/[ ().-]/g,'')])));
        const matches=await props.api.clientsRequest('duplicates?'+query,'GET',undefined,props.agency);
        const reviewed=!matches.data.length||window.confirm('Matching clients exist: '+matches.data.map(r=>r.name).join(', ')+'. Confirm a separate client?');
        if(!reviewed)return;
        const response=await props.api.clientsRequest('','POST',{
                ...input,
                request_key:key,
                duplicate_reviewed:!!matches.data.length
            },props.agency);
        choice.value={client_id:response.data.id};
        emit('client',response.data.id);
        drawer.value=false;
    }
    catch(e){
        error.value=e.message;
        fields.value=e.fields||{};
    }
    finally{
        busy.value=false;
    }
}
</script>
<template>
<div class="settings-form">
    <TextInput id="quote-title" :error="quoteErrors['definition.title']?.[0]" label="Quotation title" v-model="definition.title" maxlength="180" required/>
    <ClientPicker v-if="capabilities.includes('clients.view')" :api="api" :agency="agency" :selected-client="contact" :can-create="false" context-message="Select a canonical client or retain the linked Lead. Client creation is explicit." :model-value="choice" @update:model-value="choice=$event;emit('client',$event.client_id)"/>
    <p v-if="contact">
        Selected contact:
        {{contact.name}}
        ·
        {{contact.phone}}
        {{contact.email}}
    </p>
    <UiButton v-if="capabilities.includes('clients.view')&&capabilities.includes('clients.create')" variant="secondary" @click="open">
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
    <UiSelect id="quote-currency" label="Currency" v-model="definition.currency">
        <option v-for="currency in currencies" :key="currency">
            {{currency}}
        </option>
    </UiSelect>
    <TextInput id="quote-location" :error="quoteErrors['definition.location']?.[0]" label="Event location" v-model="definition.location" maxlength="250"/>
    <UiDrawer :open="drawer" title="New client" :busy="busy" @close="close">
        <UiRequestState :error="error"/>
        <ClientForm :initial="clientSuggestion" v-if="drawer" :fields="fields" :busy="busy" @dirty="dirty=$event;emit('dirty',true)" @submit="save"/>
        <template #footer>
            <UiButton variant="secondary" @click="close">
                Cancel
            </UiButton>
            <UiButton form="client-form" type="submit" :loading="busy">
                Save client
            </UiButton>
        </template>
    </UiDrawer>
</div>
</template>

