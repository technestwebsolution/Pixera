<script setup>
import UiButton from '../../../components/ui/UiButton.vue';
const props=defineProps({value:Object,busy:Boolean,options:Object});
const emit=defineEmits(['apply']);
</script>
<template><UiButton variant="secondary" :disabled="busy" @click="emit('apply',{archived:!(value?.archived===true||String(value?.archived)==='1')})">{{(value?.archived===true||String(value?.archived)==='1')?'Show current leads':'View archived leads'}}</UiButton></template>
