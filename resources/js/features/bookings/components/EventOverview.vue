<script setup>
import {ref} from 'vue';
import UiPageLink from '../../../components/ui/UiPageLink.vue';
import UiCard from '../../../components/ui/UiCard.vue';
import UiButton from '../../../components/ui/UiButton.vue';
import UiDrawer from '../../../components/ui/UiDrawer.vue';
import UiRequestState from '../../../components/ui/UiRequestState.vue';
import TextInput from '../../../components/ui/TextInput.vue';
import UiTextarea from '../../../components/ui/UiTextarea.vue';
import ClientPicker from '../../clients/components/ClientPicker.vue';
import PackageFields from './PackageFields.vue';
import {blankQuotation} from '../../quotations/pricing.js';
const props=defineProps({fields:{type:Object,default:()=>({})},project:Object,api:Object,agency:Object,capabilities:Array,mutate:Function,saving:Boolean,error:String});
const draft=ref(null),client=ref({}),pricing=ref(null),editPricing=ref(false),localError=ref('');
async function open(){draft.value={title:props.project.title,location:props.project.location||'',description:props.project.description||''};client.value={client_id:props.project.client_id};pricing.value=null;editPricing.value=false;if(props.project.status==='draft'&&!props.project.quotation_id&&props.capabilities.includes('projects.financial.view')){try{const r=await props.api.projectsRequest(props.project.id+'/payments','GET',undefined,props.agency.id);pricing.value=r.data.snapshot?.definition||blankQuotation('INR');}catch(e){localError.value=e.message;}}}
async function save(){if(await props.mutate('',{...draft.value,client_id:client.value.client_id||null,expected_revision:props.project.revision,...(editPricing.value?{pricing:pricing.value}:{})},'PATCH'))draft.value=null;}
</script>
<template><UiCard><h2>{{project.title}}</h2><p>{{project.number}} · {{project.status}}</p><p>{{project.location||'Venue not specified'}}</p><p>{{project.description}}</p><p>Client: {{project.client_name||(project.client_id?'Linked client':'Not selected')}}</p><p>{{project.start_date||'Dates not scheduled'}}<template v-if="project.end_date"> — {{project.end_date}}</template></p><p v-if="project.quotation_id">Accepted quotation {{project.quotation_id}} · revision {{project.quotation_revision}}</p><p v-if="project.lead_id">Linked Lead {{project.lead_id}}</p><UiButton v-if="capabilities.includes('projects.update')" variant="secondary" @click="open">Edit Event</UiButton></UiCard><UiDrawer :open="!!draft" title="Edit Event" :busy="saving" @close="draft=null"><UiRequestState :error="error||localError"/><form v-if="draft" id="event-update" class="settings-form" @submit.prevent="save"><TextInput id="edit-event-title" :error="fields.title?.[0]" v-model="draft.title" label="Event title" required/><TextInput id="edit-event-location" :error="fields.location?.[0]" v-model="draft.location" label="Venue"/><UiTextarea id="edit-event-description" :error="fields.description?.[0]" v-model="draft.description" label="Description"/><ClientPicker :error="fields.client_id?.[0]" v-if="capabilities.includes('clients.view')" v-model="client" :api="api" :agency="agency.id" :can-create="false" context-message="Select the client for this Event."/><template v-if="pricing"><label><input type="checkbox" v-model="editPricing"/> Edit draft pricing (Optional)</label><PackageFields :fields="fields" v-if="editPricing" v-model="pricing"/></template><p v-else>Accepted quotation and confirmed Event commercial terms are preserved.</p></form><template #footer><UiButton form="event-update" type="submit" :loading="saving">Save Event</UiButton></template></UiDrawer></template>
