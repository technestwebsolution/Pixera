<script setup>
import UiRepeatableFields from '../../../components/ui/UiRepeatableFields.vue';
import TextInput from '../../../components/ui/TextInput.vue';
import UiTextarea from '../../../components/ui/UiTextarea.vue';
import UiSelect from '../../../components/ui/UiSelect.vue';
const props=defineProps({
        definition:Object,
        section:String,
        totals:Object,
        catalog:Object,
        fields:{type:Object,default:()=>({})}
    });
defineEmits(['catalog-page']);
function add(){
    props.definition[props.section].push(props.section==='deliverables'?{
            heading:'',
            description:'',
            timeline:''
        }:'');
}
function move(i,d){
    const rows=props.definition[props.section];
    rows.splice(i+d,0,rows.splice(i,1)[0]);
}
</script>
<template>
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
            <TextInput :id="'deliverable-heading-'+index" label="Heading" v-model="item.heading" :error="fields['definition.deliverables.'+index+'.heading']?.[0]" :required="!!(item.description?.trim() || item.timeline?.trim())" maxlength="160"/>
            <UiTextarea :id="'deliverable-description-'+index" label="Description" v-model="item.description" :error="fields['definition.deliverables.'+index+'.description']?.[0]" maxlength="3000"/>
            <TextInput :id="'deliverable-timeline-'+index" label="Delivery timeline" v-model="item.timeline" :error="fields['definition.deliverables.'+index+'.timeline']?.[0]" maxlength="250"/>
        </template>
        <UiTextarea v-else :id="'term-'+index" label="Studio-authored term" v-model="definition.terms[index]" required :error="fields['definition.terms.'+index]?.[0]" maxlength="2000"/>
    </template>
</UiRepeatableFields>
</template>

