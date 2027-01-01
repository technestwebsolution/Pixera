<script setup>
import TextInput from '../../../components/ui/TextInput.vue';
import UiTextarea from '../../../components/ui/UiTextarea.vue';
import UiSelect from '../../../components/ui/UiSelect.vue';
defineProps({fields:{type:Object,default:()=>({})}, definition:Object});
</script>
<template>
<div class="settings-form">
    <TextInput id="quote-cover-title" label="Cover title" v-model="definition.branding.cover_title" :error="fields['definition.branding.cover_title']?.[0]" maxlength="180"/>
    <TextInput id="quote-greeting" label="Greeting" v-model="definition.branding.greeting" :error="fields['definition.branding.greeting']?.[0]" maxlength="300"/>
    <UiTextarea id="quote-intro" label="Introduction" v-model="definition.branding.intro" :error="fields['definition.branding.intro']?.[0]" maxlength="3000"/>
    <UiTextarea id="quote-about" label="About us" v-model="definition.branding.about" :error="fields['definition.branding.about']?.[0]" maxlength="6000"/>
    <TextInput id="quote-brand-color" label="Document brand colour" v-model="definition.branding.color" :error="fields['definition.branding.color']?.[0]" pattern="#[0-9a-fA-F]{6}"/>
    <UiSelect id="quote-document-font" label="Document typography" v-model="definition.branding.font" :error="fields['definition.branding.font']?.[0]">
        <option value="Arial">
            Arial
        </option>
        <option value="Georgia">
            Georgia
        </option>
    </UiSelect>
    <p class="workforce-muted">
        The studio logo is saved with the quotation when issued. Manage your logo in Studio Settings.
    </p>
</div>
</template>

