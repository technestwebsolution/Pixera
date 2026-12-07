<script setup>
import TextInput from '../../../components/ui/TextInput.vue';
import UiTextarea from '../../../components/ui/UiTextarea.vue';
import UiSelect from '../../../components/ui/UiSelect.vue';
defineProps({definition:Object});
</script>
<template>
<div class="settings-form">
    <TextInput id="quote-cover-title" label="Cover title" v-model="definition.branding.cover_title" maxlength="180"/>
    <TextInput id="quote-greeting" label="Greeting" v-model="definition.branding.greeting" maxlength="300"/>
    <UiTextarea id="quote-intro" label="Introduction" v-model="definition.branding.intro" maxlength="3000"/>
    <UiTextarea id="quote-about" label="About us" v-model="definition.branding.about" maxlength="6000"/>
    <TextInput id="quote-brand-color" label="Document brand colour" v-model="definition.branding.color" pattern="#[0-9a-fA-F]{6}"/>
    <UiSelect id="quote-document-font" label="Document typography" v-model="definition.branding.font">
        <option value="Arial">
            Arial
        </option>
        <option value="Georgia">
            Georgia
        </option>
    </UiSelect>
    <p class="workforce-muted">
        Private studio logo and cover are snapshotted when issued. Edit the originals through Studio Settings.
    </p>
</div>
</template>

