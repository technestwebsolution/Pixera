<script setup>
import UiRepeatableFields from '../../../components/ui/UiRepeatableFields.vue';
import UiButton from '../../../components/ui/UiButton.vue';
import ShootFields from './ShootFields.vue';
import { blankShoot } from '../bookingPresentation.js';
const rows = defineModel({ required: true });
const props = defineProps({fields:{type:Object,default:()=>({})}, timezone: String,roles:Array });
function move(index, direction) { rows.value.splice(index + direction, 0, rows.value.splice(index, 1)[0]); }
</script>
<template><UiRepeatableFields label="Shoots" :items="rows" @add="rows.push(blankShoot(timezone))" @remove="rows.splice($event,1)" @move="move"><template #default="{index}"><ShootFields :field-path="'shoots.'+index+'.'" :fields="fields" :roles="roles" v-model="rows[index]" :prefix="'draft-shoot-'+index" /><UiButton variant="secondary" @click="rows.splice(index+1,0,JSON.parse(JSON.stringify(rows[index])))">Duplicate shoot</UiButton></template></UiRepeatableFields></template>
