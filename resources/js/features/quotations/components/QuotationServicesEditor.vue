<script setup>
import UiSelect from '../../../components/ui/UiSelect.vue';
import ListPagination from '../../../components/ui/ListPagination.vue';
import UiRepeatableFields from '../../../components/ui/UiRepeatableFields.vue';
import TextInput from '../../../components/ui/TextInput.vue';
import UiTextarea from '../../../components/ui/UiTextarea.vue';
import {quotationMoney} from '../pricing.js';
const props=defineProps({
        definition:Object,
        totals:Object,
        catalog:Object,
        fields:{type:Object,default:()=>({})}
    });
defineEmits(['catalog-page']);
function serviceError(index, key) {
    const field = 'services.' + index + '.' + key;
    return (props.fields['definition.' + field] || props.fields[field])?.[0];
}
function move(i,d){
    const rows=props.definition.services;
    rows.splice(i+d,0,rows.splice(i,1)[0]);
}
</script>
<template>
<UiRepeatableFields label="Services" :items="definition.services" @add="definition.services.push({title:'',date:null,description:'',quantity:'1',rate:''})" @remove="definition.services.splice($event,1)" @move="move">
    <template #default="{item,index}">
        <TextInput :id="'service-title-'+index" label="Day / service title" v-model="item.title" :error="serviceError(index, 'title')" maxlength="160" required/>
        <TextInput :id="'service-date-'+index" label="Event date" v-model="item.date" :error="serviceError(index, 'date')" type="date"/>
        <UiSelect v-if="catalog?.available" :id="'service-role-'+index" label="Add configured crew role" model-value="" @update:model-value="item.description=(item.description?item.description+'\n':'')+$event">
            <option value="">
                Choose a role
            </option>
            <option v-for="role in catalog.data" :key="role.id" :value="role.name">
                {{role.name}}
            </option>
        </UiSelect>
        <UiTextarea :id="'service-description-'+index" label="Crew requirement / service description" v-model="item.description" :error="serviceError(index, 'description')" maxlength="1000"/>
        <div class="client-form-pair">
            <TextInput :id="'service-quantity-'+index" label="Quantity" v-model="item.quantity" :error="serviceError(index, 'quantity')" :required="definition.pricing_mode==='lines'" inputmode="decimal"/>
            <TextInput :id="'service-rate-'+index" label="Rate" v-model="item.rate" :error="serviceError(index, 'rate')" :required="definition.pricing_mode==='lines'" inputmode="decimal"/>
        </div>
        <p v-if="definition.pricing_mode==='lines'">
            Amount:
            {{quotationMoney(totals.line_amounts?.[index],definition.currency)}}
        </p>
    </template>
</UiRepeatableFields>
<ListPagination v-if="catalog?.available" :meta="catalog" @page="$emit('catalog-page',$event)"/>
<p class="workforce-muted">
    Crew requirements are proposals. They do not assign employees or reserve bookings.
</p>
</template>

