<script setup>
import {ref,onBeforeUnmount} from 'vue';
import UiCard from '../../../components/ui/UiCard.vue';
import UiButton from '../../../components/ui/UiButton.vue';
import UiFileUpload from '../../../components/ui/UiFileUpload.vue';
import TextInput from '../../../components/ui/TextInput.vue';
const props=defineProps({fields:{type:Object,default:()=>({})},data:Object,mutate:Function,saving:Boolean,api:Object,agency:Object,project:String});
let disposed=false;onBeforeUnmount(()=>disposed=true);
const file=ref(null),label=ref(''),error=ref('');
async function upload(){if(!file.value)return;const body=new FormData();body.append('file',file.value);body.append('label',label.value);if(await props.mutate('documents',body)){file.value=null;label.value='';}}
async function download(row){try{const blob=await props.api.projectsBlob(props.project+'/documents/'+row.id+'/download',props.agency.id);if(disposed)return;const url=URL.createObjectURL(blob);const a=document.createElement('a');a.href=url;a.download=row.label;a.click();setTimeout(()=>URL.revokeObjectURL(url),1000);}catch(e){error.value=e.message;}}
</script>
<template><div class="settings-form"><form @submit.prevent="upload"><TextInput id="document-label" v-model="label" :error="fields.label?.[0]" label="Document label" required maxlength="200"/><UiFileUpload required :error="fields.file?.[0]" label="Private document (up to 10 MB)" accept=".pdf,.txt,.jpg,.jpeg,.png,.webp" @select="file=$event"/><UiButton type="submit" :loading="saving" :disabled="!file">Upload privately</UiButton></form><p v-if="error" role="alert">{{error}}</p><UiCard v-for="row in data?.data||[]" :key="row.id"><TextInput :id="'document-'+row.id" v-model="row.label" required maxlength="200" :error="fields.label?.[0]" label="Display label"/><p>{{row.mime}} · {{row.bytes}} bytes · {{row.archived_at?'Archived':'Private'}}</p><div class="admin-actions"><UiButton v-if="!row.archived_at" variant="secondary" @click="download(row)">Download</UiButton><UiButton variant="secondary" @click="mutate('documents/'+row.id,{label:row.label,expected_revision:row.revision},'PATCH')">Rename</UiButton><UiButton variant="secondary" @click="mutate('documents/'+row.id,{label:row.label,expected_revision:row.revision,archive:!row.archived_at},'PATCH')">{{row.archived_at?'Restore':'Archive'}}</UiButton></div></UiCard></div></template>
