<script setup>
import TextInput from '../../../components/ui/TextInput.vue';
import UiTextarea from '../../../components/ui/UiTextarea.vue';
import UiFileUpload from '../../../components/ui/UiFileUpload.vue';
import {ref,onBeforeUnmount} from 'vue';
import UiCard from '../../../components/ui/UiCard.vue';
import UiButton from '../../../components/ui/UiButton.vue';
import UiSelect from '../../../components/ui/UiSelect.vue';
import UiRequestState from '../../../components/ui/UiRequestState.vue';
import UiPageLink from '../../../components/ui/UiPageLink.vue';
const props=defineProps({api:Object,agency:String});
const emit=defineEmits(['navigate']);
const reviewValues=ref({});
const fields=ref({}),doc=ref(null),mode=ref('native'),reviewed=ref(false),busy=ref(false),error=ref(''),page=ref(1),preview=ref('');
let disposed=false;
async function image(){
    try{
        const blob=await props.api.quotationsBlob('documents/'+doc.value.id+'/preview?page='+page.value,props.agency);
        if(disposed)return;
        if(preview.value)URL.revokeObjectURL(preview.value);
        preview.value=URL.createObjectURL(blob);
    }
    catch(e){
        fields.value=e.fields||{};error.value=e.message;
    }
}
async function upload(file){
    if(!file||busy.value)return;
    busy.value=true;
    error.value='';
    try{
        const form=new FormData();
        form.append('file',file);
        const result=await props.api.quotationsRequest('imports','POST',form,props.agency);
        if(disposed)return;
        doc.value=result.data;
        reviewValues.value={...Object.fromEntries((doc.value.inspection.suggestions||[]).map(s=>[s.field,s.value])),...doc.value.inspection.reviewed_values};
        for(const key of ['title','currency','client_name','phone','email','event_name','event_date','valid_until','package_price','discount','tax_rate','terms','about'])reviewValues.value[key]??='';
        await image();
    }
    catch(e){
        fields.value=e.fields||{};error.value=e.message;
    }
    finally{
        busy.value=false;
    }
}
async function confirmReview(){
    if(busy.value||!reviewed.value)return;
    busy.value=true;
    try{
        await props.api.quotationsRequest('documents/'+doc.value.id+'/review','POST',{review_values:reviewValues.value,expected_revision:doc.value.inspection.review_revision||0},props.agency);
        emit('navigate','/quotations/new?source='+doc.value.id+'&mode='+mode.value);
    }
    catch(e){
        fields.value=e.fields||{};error.value=e.message;
    }
    finally{
        busy.value=false;
    }
}
onBeforeUnmount(()=>{
        disposed=true;
        if(preview.value)URL.revokeObjectURL(preview.value);
    }
);
</script>
<template>
<UiCard>
    <h2>
        Import existing quotation PDF
    </h2>
    <p>
        Originals remain private and immutable. Supported local PDFs: up to 10 MB and 30 pages. Encrypted, signed, dynamic XFA and active-content documents are rejected.
    </p>
    <UiFileUpload required :error="fields.file?.[0]" label="Choose PDF" accept="application/pdf,.pdf" :disabled="busy" @select="upload"/>
    <UiRequestState :loading="busy" :error="error"/>
    <template v-if="doc">
        <h3>
            {{doc.filename}}
        </h3>
        <p>
            {{doc.page_count}}
            pages ·
            {{doc.bytes}}
            bytes · Checksum recorded
        </p>
        <UiSelect id="quotation-import-mode" required label="Import mode" v-model="mode">
            <option value="native">
                A · Extract, review and rebuild in Pixera
            </option>
            <option value="mapped">
                B · Preserve original design with safe mapped replacements
            </option>
            <option value="attachment">
                C · Keep original as an attachment
            </option>
        </UiSelect>
        <p v-if="!doc.inspection.text_available">
            No supported text layer was found. Enter fields manually or map page regions. No external OCR is used.
        </p>
        <div class="quote-import-review">
            <section>
                <img v-if="preview" :src="preview" alt="Original PDF page preview"/>
                <div class="admin-actions">
                    <UiButton variant="secondary" :disabled="page<=1" @click="page--;image()">
                        Previous page
                    </UiButton>
                    <span>
                        {{page}}
                        /
                        {{doc.page_count}}
                    </span>
                    <UiButton variant="secondary" :disabled="page>=doc.page_count" @click="page++;image()">
                        Next page
                    </UiButton>
                </div>
            </section>
            <section>
                <h3>
                    Extracted suggestions — review required
                </h3>
                <ul>
                    <li v-for="(suggestion,i) in doc.inspection.suggestions" :key="i">
                        Page
                        {{suggestion.page}}
                        ·
                        {{suggestion.field}}
                        :
                        {{suggestion.value}}
                        (
                        {{suggestion.certainty}}
                        )
                    </li>
                </ul>
                <details open>
                    <summary>
                        Correct extracted values before confirmation
                    </summary>
                    <div class="settings-form">
                        <template v-for="(value,key) in reviewValues" :key="key">
                            <UiTextarea v-if="['terms','about','deliverables','payments','services','crew'].includes(key)" :id="'review-'+key" :label="key.replaceAll('_',' ')+' (reviewed text)'" v-model="reviewValues[key]" :error="fields['review_values.'+key]?.[0]" maxlength="6000"/>
                            <TextInput v-else :id="'review-'+key" :label="key.replaceAll('_',' ')+' (reviewed text)'" v-model="reviewValues[key]" :error="fields['review_values.'+key]?.[0]" maxlength="6000"/>
                        </template>
                    </div>
                </details>
                <p>
                    Missing fields are left empty. Suggestions are not authoritative totals and are not silently copied to a client.
                </p>
                <details v-for="p in doc.inspection.pages" :key="p.page">
                    <summary>
                        Page
                        {{p.page}}
                        extracted text
                    </summary>
                    <pre class="quote-extracted-text">
                        {{p.text||'No text layer.'}}
                    </pre>
                </details>
                <label>
                    <input type="checkbox" v-model="reviewed"/>
                    I reviewed the source. I will select the canonical client and correct all structured fields in the editor. (Required)
                </label>
                <UiButton :disabled="!reviewed" :loading="busy" @click="confirmReview">
                    Continue to editor
                </UiButton>
            </section>
        </div>
        <p v-if="mode==='attachment'">
            Editing structured fields does not change the original attachment. Review its financial values separately before issuance.
        </p>
    </template>
    <hr/>
    <h3>
        Google Drive
    </h3>
    <p>
        No supported agency Drive connection is available. Local import is independent.
    </p>
    <UiPageLink href="/settings/google-drive" @navigate="emit('navigate',$event)">
        Open Settings → Google Drive
    </UiPageLink>
</UiCard>
</template>

