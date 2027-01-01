<script setup>
import {ref,computed,watch,onBeforeUnmount} from 'vue';
import UiButton from './UiButton.vue';
import TextInput from './TextInput.vue';
import UiSelect from './UiSelect.vue';
import UiTextarea from './UiTextarea.vue';
const props=defineProps({
        image:String,
        errors:{type:Object,default:()=>({})},
        page:{type:Number,default:1},
        properties:Array,
        sourceFields:Array,
        displayValues:Object,
        pageWidth:Number
    });
const model=defineModel({default:()=>[]});
const selected=ref(-1),surface=ref(null);
let drag;
const field=computed(()=>model.value[selected.value]);
function fieldError(key) {
    return props.errors['definition.mappings.' + selected.value + '.' + key]?.[0];
}
watch(() => props.errors, errors => {
    const key = Object.keys(errors).find(key => key.startsWith('definition.mappings.'));
    if (key) selected.value = Number(key.split('.')[2]);
}, { immediate: true });
function add(source){
    model.value.push({
            page:props.page,
            x:source?.rect?.[0]??.1,
            y:source?.rect?.[1]??.1,
            width:source?.rect?.[2]??.5,
            height:source?.rect?.[3]??.08,
            property:'custom_text',
            font:'Helvetica',
            font_size:12,
            color:'#000000',
            align:'left',
            fit:true,
            multiline:true,
            custom_text:source?.value||''
        });
    selected.value=model.value.length-1;
}
function number(key,value){
    if(field.value)field.value[key]=Number(value);
}
function start(event,index,resize=false){
    if(event.button!==0)return;
    selected.value=index;
    const box=surface.value.getBoundingClientRect();
    drag={
        index,
        resize,
        x:event.clientX,
        y:event.clientY,
        box,
        initial:{...model.value[index]}
    };
    event.currentTarget.setPointerCapture?.(event.pointerId);
    event.preventDefault();
}
function move(event){
    if(!drag)return;
    const f=model.value[drag.index],a=drag.initial,dx=(event.clientX-drag.x)/drag.box.width,dy=(event.clientY-drag.y)/drag.box.height;
    if(drag.resize){
        f.width=Math.max(.01,Math.min(1-a.x,a.width+dx));
        f.height=Math.max(.01,Math.min(1-a.y,a.height+dy));
    }
    else{
        f.x=Math.max(0,Math.min(1-a.width,a.x+dx));
        f.y=Math.max(0,Math.min(1-a.height,a.y+dy));
    }
}
function stop(){
    drag=null;
}
onBeforeUnmount(stop);
</script>
<template>
<div class="pdf-mapper">
    <section>
        <UiButton variant="secondary" @click="add()">
            Add editable region
        </UiButton>
        <p>
            Drag a region or edit its normalized coordinates. The lower-right handle resizes it.
        </p>
        <div ref="surface" class="pdf-map-surface" @pointermove="move" @pointerup="stop" @pointercancel="stop">
            <img :src="image" alt="Original PDF page" draggable="false"/>
            <template v-for="(f,index) in model" :key="index">
                <button v-if="f.page===page" type="button" class="pdf-field-region" :class="{'is-selected':selected===index}" :style="{left:f.x*100+'%',top:f.y*100+'%',width:f.width*100+'%',height:f.height*100+'%',fontSize:(f.font_size*100/(pageWidth||595))+'cqw',fontFamily:f.font,textAlign:f.align,whiteSpace:f.multiline?'pre-wrap':'nowrap',color:f.color}" :aria-label="'Select mapped field '+(index+1)+' '+f.property" @click="selected=index" @pointerdown="start($event,index)">
                    <span>
                        {{f.property==='custom_text'?f.custom_text:(displayValues?.[f.property]||f.property)}}
                    </span>
                    <span class="pdf-resize-handle" @pointerdown.stop="start($event,index,true)">
                    </span>
                </button>
            </template>
        </div>
    </section>
    <section class="settings-form">
        <h3>
            Field properties
        </h3>
        <UiSelect id="mapped-selection" label="Selected field" :model-value="String(selected)" @update:model-value="selected=Number($event)">
            <option value="-1">
                Select a field
            </option>
            <option v-for="(f,i) in model" :key="i" :value="String(i)">
                Page
                {{f.page}}
                ·
                {{f.property}}
            </option>
        </UiSelect>
        <template v-if="field">
            <UiSelect id="mapped-property" label="Quotation property" v-model="field.property" :error="fieldError('property')" required>
                <option v-for="property in properties" :key="property" :value="property">
                    {{property}}
                </option>
            </UiSelect>
            <TextInput v-for="key in ['page','x','y','width','height','font_size']" :id="'mapped-'+key" :key="key" :label="key.replaceAll('_',' ')" type="number" :model-value="String(field[key])" required :error="fieldError(key)" step="0.01" @update:model-value="number(key,$event)"/>
            <UiSelect id="mapped-font" label="Font" v-model="field.font" :error="fieldError('font')" required>
                <option>
                    Helvetica
                </option>
                <option>
                    Times-Roman
                </option>
                <option>
                    Courier
                </option>
            </UiSelect>
            <TextInput id="mapped-color" label="Document text colour" v-model="field.color" :error="fieldError('color')" required/>
            <UiSelect id="mapped-align" label="Alignment" v-model="field.align" :error="fieldError('align')" required>
                <option value="left">
                    Left
                </option>
                <option value="center">
                    Centre
                </option>
                <option value="right">
                    Right
                </option>
            </UiSelect>
            <label>
                <input type="checkbox" v-model="field.fit"/>
                Fit text down to 6pt (Optional)
            </label>
            <label>
                <input type="checkbox" v-model="field.multiline"/>
                Multiline text (Optional)
            </label>
            <UiTextarea v-if="field.property==='custom_text'" id="mapped-custom" label="Custom text" v-model="field.custom_text" :error="fieldError('custom_text')" maxlength="3000"/>
            <UiButton variant="secondary" @click="model.splice(selected,1);selected=-1">
                Remove region
            </UiButton>
        </template>
        <h3>
            Detected text form fields
        </h3>
        <UiButton v-for="(source,i) in sourceFields||[]" :key="i" variant="secondary" @click="add(source)">
            Map
            {{source.name}}
        </UiButton>
        <p v-if="!sourceFields?.length">
            No supported text form fields detected. Add static regions manually.
        </p>
    </section>
</div>
</template>

