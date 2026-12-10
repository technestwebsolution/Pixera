<script setup>
import {computed} from 'vue';
import UiCard from '../ui/UiCard.vue';
import UiSectionHeader from '../ui/UiSectionHeader.vue';
import UiButton from '../ui/UiButton.vue';
const props=defineProps({tenant:{type:Object,required:true},busy:Boolean});
defineEmits(['refresh']);
const message=computed(()=>({
    pending:['Preparing your studio','Your studio workspace is queued for setup.'],
    provisioning:['Preparing your studio','Your studio workspace is being prepared.'],
    migrating:['Preparing your studio','Studio setup is applying its latest updates.'],
    initializing:['Preparing your studio','Studio defaults are being initialized.'],
    verifying:['Verifying your studio','Studio access and setup are being checked.'],
    maintenance:['Studio maintenance','Business data is temporarily unavailable while a controlled operation completes.'],
    failed:['Studio setup needs attention','A setup operation failed. Contact a platform administrator to review and retry it.'],
    suspended:['Studio unavailable','This studio is currently unavailable.'],
    incompatible:['Studio update required','Your studio needs an update before you can continue.'],
}[props.tenant.status]||['Studio unavailable','Your studio is temporarily unavailable.']));
</script>
<template><UiCard><UiSectionHeader :title="message[0]" :description="message[1]"/><p role="status">Status: {{tenant.status.replaceAll('_',' ')}}</p><UiButton variant="secondary" :loading="busy" @click="$emit('refresh')">Check studio status</UiButton></UiCard></template>
