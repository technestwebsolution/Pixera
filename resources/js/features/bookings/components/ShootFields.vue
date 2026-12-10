<script setup>
import UiSelect from '../../../components/ui/UiSelect.vue';
import TextInput from '../../../components/ui/TextInput.vue';
import UiTextarea from '../../../components/ui/UiTextarea.vue';
import UiButton from '../../../components/ui/UiButton.vue';
import UiRepeatableFields from '../../../components/ui/UiRepeatableFields.vue';
const shoot = defineModel({ required: true });
defineProps({ roles: {type:Array,default:()=>[]}, prefix: { type: String, default: 'shoot' } });
function move(index, direction) { shoot.value.requirements.splice(index + direction, 0, shoot.value.requirements.splice(index, 1)[0]); }
</script>
<template>
    <TextInput :id="prefix+'-title'" v-model="shoot.title" label="Shoot title" required maxlength="200" />
    <TextInput :id="prefix+'-type'" v-model="shoot.event_type" label="Shoot type" maxlength="150" />
    <div class="client-form-pair">
        <TextInput :id="prefix+'-start'" v-model="shoot.local_start" label="Start date and time" type="datetime-local" required />
        <TextInput :id="prefix+'-end'" v-model="shoot.local_end" label="End date and time" type="datetime-local" required />
    </div>
    <p class="muted">Times use {{ shoot.timezone }}. For overnight shoots, select the following date for the end.</p>
    <TextInput :id="prefix+'-venue'" v-model="shoot.venue" label="Venue" maxlength="250" />
    <UiTextarea :id="prefix+'-instructions'" v-model="shoot.instructions" label="Internal instructions" maxlength="5000" />
    <UiRepeatableFields label="Crew requirements" :items="shoot.requirements" @add="shoot.requirements.push({role:'',quantity:1,instructions:''})" @remove="shoot.requirements.splice($event,1)" @move="move">
        <template #default="{item,index}"><UiSelect :id="prefix+'-role-'+index" v-model="item.role" label="Configured crew role"><option value="">Choose studio crew role</option><option v-for="role in roles" :key="role.id" :value="role.name">{{role.name}}</option></UiSelect><TextInput :id="prefix+'-quantity-'+index" :model-value="String(item.quantity)" @update:model-value="item.quantity=Number($event)" label="Required quantity" type="number" min="1" max="100" required /></template>
    </UiRepeatableFields>
</template>
