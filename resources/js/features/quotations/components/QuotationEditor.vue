<script setup>
import {ref,watch,onBeforeUnmount,defineAsyncComponent} from 'vue';
import UiButton from '../../../components/ui/UiButton.vue';
import UiCard from '../../../components/ui/UiCard.vue';
import TextInput from '../../../components/ui/TextInput.vue';
import UiSelect from '../../../components/ui/UiSelect.vue';
import QuotationClientSection from './QuotationClientSection.vue';
import QuotationServicesEditor from './QuotationServicesEditor.vue';
import QuotationPricingEditor from './QuotationPricingEditor.vue';
import QuotationRepeatableSections from './QuotationRepeatableSections.vue';
import QuotationBrandingEditor from './QuotationBrandingEditor.vue';
import QuotationPreview from './QuotationPreview.vue';
const PdfEditor=defineAsyncComponent(()=>import('./QuotationPdfEditor.vue'));
const props=defineProps({
        definition:Object,
        totals:Object,
        options:Object,
        contact:Object,
        source:Object,
        api:Object,
        agency:Object,
        capabilities:Array,
        clientId:String,
        leadId:String,
        template:Boolean,
        templateName:String,
        templatePrivacy:Boolean,
        number:String,
        fields:{type:Object,default:()=>({})}
    });
defineEmits(['client','update:templateName','update:templatePrivacy','navigate','dirty']);
const sections=['Client and event','Days and crew','Pricing','Deliverables','Terms','Cover and About Us','Template preferences'];
const section=ref(sections[0]),mode=ref('editor'),catalog=ref(null);
let generation=0;
async function loadCatalog(page=1){
    const category=section.value==='Days and crew'?'crew_roles':'deliverable_types';
    const ticket=++generation;
    try{
        const response=await props.api.quotationsRequest('catalog?'+new URLSearchParams({category,page}),'GET',undefined,props.agency.id);
        if(ticket===generation)catalog.value=response.data;
    }
    catch{
        if(ticket===generation)catalog.value=null;
    }
}
watch(section,()=>{
        generation++;
        catalog.value=null;
        if(['Days and crew','Deliverables'].includes(section.value))loadCatalog();
    }
);
onBeforeUnmount(()=>generation++);
</script>
<template>
<div class="quotation-editor">
    <div class="quote-mobile-modes">
        <UiButton :variant="mode==='editor'?'primary':'secondary'" :aria-pressed="mode === 'editor'" @click="mode='editor'">
            Editor
        </UiButton>
        <UiButton :variant="mode==='preview'?'primary':'secondary'" :aria-pressed="mode === 'preview'" @click="mode='preview'">
            Preview
        </UiButton>
    </div>
    <div class="quotation-editor-columns">
        <section class="quotation-edit-panel" :class="{'is-mobile-hidden':mode!=='editor'}">
            <nav class="workforce-tabs" aria-label="Quotation editor sections">
                <UiButton v-for="s in sections" :key="s" :aria-pressed="section === s" :variant="section===s?'primary':'secondary'" @click="section=s">
                    {{s}}
                </UiButton>
            </nav>
            <UiSelect id="quotation-section" v-model="section" label="Editor section">
                <option v-for="item in sections" :key="item" :value="item">{{ item }}</option>
            </UiSelect>
            <UiCard>
                <h2>
                    {{section}}
                </h2>
                <QuotationClientSection :quote-errors="fields" :client-suggestion="{name:source?.inspection?.reviewed_values?.client_name||'',phone:source?.inspection?.reviewed_values?.phone||'',email:source?.inspection?.reviewed_values?.email||''}" v-if="section==='Client and event'&&!template" :definition="definition" :fields="fields" :api="api" :agency="agency.id" :contact="contact" :client-id="clientId" :lead-id="leadId" :capabilities="capabilities" @dirty="$emit('dirty',$event)" @client="$emit('client',$event)"/>
                <p v-else-if="section==='Client and event'">
                    Reusable templates exclude client identities, event dates and locations.
                </p>
                <QuotationServicesEditor :catalog="catalog" @catalog-page="loadCatalog" v-else-if="section==='Days and crew'" :definition="definition" :fields="fields" :totals="totals"/>
                <QuotationPricingEditor v-else-if="section==='Pricing'" :definition="definition" :fields="fields" :totals="totals"/>
                <QuotationRepeatableSections :catalog="catalog" @catalog-page="loadCatalog" v-else-if="['Deliverables','Terms'].includes(section)" :definition="definition" :fields="fields" :totals="totals" :section="section==='Deliverables'?'deliverables':'terms'"/>
                <QuotationBrandingEditor v-else-if="section==='Cover and About Us'" :definition="definition" :fields="fields"/>
                <div v-else class="settings-form">
                    <p>
                        Saved templates copy structure, prices, services and studio-authored content. Future edits do not change existing quotations.
                    </p>
                    <template v-if="template">
                        <TextInput id="quote-template-name" label="Template name" :model-value="templateName" @update:model-value="$emit('update:templateName',$event)" maxlength="120"/>
                        <label>
                            <input type="checkbox" :checked="templatePrivacy" @change="$emit('update:templatePrivacy',$event.target.checked)"/>
                            I reviewed this template and removed previous-client information from its retained content.
                        </label>
                    </template>
                    <UiSelect id="quote-pdf-mode" label="Document output" v-model="definition.pdf_mode">
                        <option value="native">
                            Native Pixera document
                        </option>
                        <option v-if="source" value="mapped">
                            Preserve source design with mapped replacements
                        </option>
                        <option v-if="source&&!template" value="attachment">
                            Immutable original attachment
                        </option>
                    </UiSelect>
                    <p v-if="!source">
                        Import a PDF first to create a mapped template.
                    </p>
                    <label v-if="definition.pdf_mode==='attachment'">
                        <input type="checkbox" v-model="definition.privacy_reviewed"/>
                        I reviewed every original page for previous-client information.
                    </label>
                    <label v-if="definition.pdf_mode==='attachment'">
                        <input type="checkbox" v-model="definition.financial_reviewed"/>
                        The original attachment’s financial fields match this structured record.
                    </label>
                </div>
            </UiCard>
            <PdfEditor :contact="contact" :number="number" v-if="source&&definition.pdf_mode==='mapped'" :definition="definition" :fields="fields" :document="source" :api="api" :agency="agency.id"/>
        </section>
        <aside class="quotation-preview-panel" :class="{'is-mobile-hidden':mode!=='preview'}">
            <p class="workforce-muted">
                Page breaks may change. Review the final PDF before sharing.
            </p>
            <QuotationPreview :definition="definition" :fields="fields" :totals="totals" :client="contact" :snapshot="{branding:options?.branding||{}}"/>
        </aside>
    </div>
</div>
</template>

