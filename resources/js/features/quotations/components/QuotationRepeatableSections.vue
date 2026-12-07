<script setup>
import UiRepeatableFields from '../../../components/ui/UiRepeatableFields.vue';
import TextInput from '../../../components/ui/TextInput.vue';
import UiTextarea from '../../../components/ui/UiTextarea.vue';
import UiSelect from '../../../components/ui/UiSelect.vue';
import {quotationMoney} from '../pricing.js';
const props=defineProps({
        definition:Object,
        section:String,
        totals:Object,
        catalog:Object
    });
defineEmits(['catalog-page']);
function add(){
    props.definition[props.section].push(props.section==='deliverables'?{
            heading:'',
            description:'',
            timeline:''
        }:props.section==='payments'?{
            label:'',
            value:'0',
            due_date:null,
            milestone:''
        }:'');
}
function move(i,d){
    const rows=props.definition[props.section];
    rows.splice(i+d,0,rows.splice(i,1)[0]);
}
</script>
<template>
<UiSelect v-if="section==='payments'" id="quote-payment-mode" label="Schedule mode" v-model="definition.payment_mode">
    <option value="percent">
        Percentages
    </option>
    <option value="fixed">
        Fixed amounts
    </option>
</UiSelect>
<UiRepeatableFields :label="section" :items="definition[section]" @add="add" @remove="definition[section].splice($event,1)" @move="move">
    <template #default="{item,index}">
        <template v-if="section==='deliverables'">
            <UiSelect v-if="catalog?.available" :id="'deliverable-type-'+index" label="Configured deliverable type" model-value="" @update:model-value="item.heading=$event">
                <option value="">
                    Choose a type
                </option>
                <option v-for="type in catalog.data" :key="type.id" :value="type.name">
                    {{type.name}}
                </option>
            </UiSelect>
            <TextInput :id="'deliverable-heading-'+index" label="Heading" v-model="item.heading" maxlength="160"/>
            <UiTextarea :id="'deliverable-description-'+index" label="Description" v-model="item.description" maxlength="3000"/>
            <TextInput :id="'deliverable-timeline-'+index" label="Delivery timeline" v-model="item.timeline" maxlength="250"/>
        </template>
        <template v-else-if="section==='payments'">
            <TextInput :id="'payment-label-'+index" label="Instalment label" v-model="item.label" maxlength="120"/>
            <TextInput :id="'payment-value-'+index" :label="definition.payment_mode==='percent'?'Percentage':'Fixed amount'" v-model="item.value" inputmode="decimal"/>
            <TextInput :id="'payment-date-'+index" label="Optional due date" v-model="item.due_date" type="date"/>
            <TextInput :id="'payment-milestone-'+index" label="Milestone" v-model="item.milestone" maxlength="250"/>
            <p>
                {{quotationMoney(totals.instalments?.[index],definition.currency)}}
            </p>
        </template>
        <UiTextarea v-else :id="'term-'+index" label="Studio-authored term" v-model="definition.terms[index]" maxlength="2000"/>
    </template>
</UiRepeatableFields>
<p v-if="section==='payments'" :class="totals.schedule_valid?'workforce-muted':'field-error'">
    {{totals.schedule_valid?'Schedule totals are valid. No payments are recorded.':'Draft schedule is incomplete. It must total 100% or the grand total before issuance.'}}
</p>
</template>

