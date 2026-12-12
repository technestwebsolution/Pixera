<script setup>
import {ref} from 'vue';
import UiButton from './UiButton.vue';
const props=defineProps({pages:{type:Number,default:1},label:{type:String,default:'Document preview'}});
const page=ref(1),zoom=ref(75),region=ref(null);
async function fullscreen(){
    try{
        if(document.fullscreenElement)await document.exitFullscreen();
        else await region.value?.requestFullscreen();
    }
    catch{ /* Browser may disallow fullscreen. */ }
}
</script>
<template>
<section ref="region" class="ui-document-preview" :aria-label="label">
    <div class="workforce-toolbar">
        <UiButton variant="secondary" :disabled="page<=1" @click="page--">
            Previous page
        </UiButton>
        <span>
            {{Math.min(page,pages)}}
            /
            {{pages}}
        </span>
        <UiButton variant="secondary" :disabled="page>=pages" @click="page++">
            Next page
        </UiButton>
        <label>
            Zoom
            <select v-model.number="zoom">
                <option v-for="value in [50,75,100,125]" :key="value" :value="value">
                    {{value}}
                    %
                </option>
            </select>
        </label>
        <UiButton variant="secondary" @click="fullscreen">
            Full screen
        </UiButton>
    </div>
    <div class="document-scroll" tabindex="0">
        <div class="document-sheet" :style="{zoom:zoom/100}">
            <slot :page="Math.min(page,pages)"/>
        </div>
    </div>
</section>
</template>

