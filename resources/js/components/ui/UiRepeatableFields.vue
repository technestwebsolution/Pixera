<script setup>
import UiButton from './UiButton.vue';
defineProps({
        items:Array,
        label:String,
        disabled:Boolean
    });
defineEmits(['add','remove','move']);
</script>
<template>
<section class="settings-form">
    <div class="workforce-toolbar">
        <h3>
            {{label}}
        </h3>
        <UiButton variant="secondary" :disabled="disabled" @click="$emit('add')">
            Add
            {{label.toLowerCase()}}
        </UiButton>
    </div>
    <div v-for="(item,index) in items" :key="index" class="quote-repeat-row">
        <slot :item="item" :index="index"/>
        <div class="admin-actions">
            <UiButton variant="secondary" :disabled="disabled||index===0" :aria-label="'Move '+label+' '+(index+1)+' up'" @click="$emit('move',index,-1)">
                Up
            </UiButton>
            <UiButton variant="secondary" :disabled="disabled||index===items.length-1" :aria-label="'Move '+label+' '+(index+1)+' down'" @click="$emit('move',index,1)">
                Down
            </UiButton>
            <UiButton variant="secondary" :disabled="disabled" :aria-label="'Remove '+label+' '+(index+1)" @click="$emit('remove',index)">
                Remove
            </UiButton>
        </div>
    </div>
    <p v-if="!items.length" class="workforce-muted">
        No
        {{label.toLowerCase()}}
        added.
    </p>
</section>
</template>

