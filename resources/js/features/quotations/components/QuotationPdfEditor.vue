<script setup>
import {computed,ref,watch,onBeforeUnmount,defineAsyncComponent} from 'vue';
import UiButton from '../../../components/ui/UiButton.vue';
import UiRequestState from '../../../components/ui/UiRequestState.vue';
const Mapper=defineAsyncComponent(()=>import('../../../components/ui/UiPdfFieldMapper.vue'));
import {mappingValues} from '../pricing.js';
const props=defineProps({
        definition:Object,
        fields:{type:Object,default:()=>({})},
        document:Object,
        api:Object,
        agency:String,
        contact:Object,
        number:String
    });
const page=ref(1),image=ref(''),error=ref('');
let generation=0;
watch(() => props.fields, fields => {
    const key = Object.keys(fields).find(key => key.startsWith('definition.mappings.'));
    if (!key) return;
    const targetPage = props.definition.mappings[Number(key.split('.')[2])]?.page;
    if (targetPage >= 1 && targetPage <= props.document.page_count) page.value = targetPage;
}, { immediate: true });
const properties=computed(()=>['client.name','client.phone','client.email','title','event_date','valid_until','number','package_price','subtotal','discount','tax','total','amount_words','deliverables','terms','custom_text',...props.definition.services.flatMap((r,i)=>['quantity','rate','amount','description'].map(k=>'services.'+i+'.'+k))]);
watch(()=>[props.document?.id,page.value],async()=>{
        const ticket=++generation;
        if(!props.document)return;
        error.value='';
        try{
            const blob=await props.api.quotationsBlob('documents/'+props.document.id+'/preview?page='+page.value,props.agency);
            if(ticket!==generation)return;
            if(image.value)URL.revokeObjectURL(image.value);
            image.value=URL.createObjectURL(blob);
        }
        catch(e){
            if(ticket===generation)error.value=e.message;
        }
    }
    ,{immediate:true});
onBeforeUnmount(()=>{
        generation++;
        if(image.value)URL.revokeObjectURL(image.value);
    }
);
</script>
<template>
<section class="settings-form">
    <p>
        Preserve-design output uses a flattened page background with designated source pixels removed before replacement. It does not preserve interactive forms or digital signatures. White backgrounds are used within mapped regions.
    </p>
    <div class="admin-actions">
        <UiButton variant="secondary" :disabled="page<=1" @click="page--">
            Previous PDF page
        </UiButton>
        <span>
            {{page}}
            /
            {{document?.page_count}}
        </span>
        <UiButton variant="secondary" :disabled="page>=document?.page_count" @click="page++">
            Next PDF page
        </UiButton>
    </div>
    <UiRequestState :error="error"/>
    <Mapper :errors="fields" v-if="image" v-model="definition.mappings" :page="page" :image="image" :properties="properties" :display-values="mappingValues(definition,contact,number)" :page-width="document?.inspection?.pages?.[page-1]?.width" :source-fields="document?.inspection?.fields?.filter(f=>f.page===page)||[]"/>
    <label>
        <input type="checkbox" v-model="definition.privacy_reviewed"/>
        I reviewed every page, including unmapped text and images, for previous-client information. (Required to issue)
    </label>
    <label>
        <input type="checkbox" v-model="definition.financial_reviewed"/>
        I reviewed every retained and mapped financial value. Unmapped original amounts may remain visible. (Required to issue)
    </label>
    <p>
        Overflow prevents PDF generation. Resize regions or enable fit text. Automatic review cannot detect every amount embedded in an image.
    </p>
</section>
</template>

