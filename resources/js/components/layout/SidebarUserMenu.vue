<script setup>
import { ref, watch } from 'vue';
import AppIcon from '../ui/AppIcon.vue';
import UiButton from '../ui/UiButton.vue';
import { initials } from './studioNavigation.js';

const props = defineProps({
    name: String, role: String, collapsed: Boolean, working: Boolean, interactive: Boolean,
});
defineEmits(['switch-agency', 'logout']);
const menu = ref(null);

function close() {
    if (menu.value) menu.value.open = false;
}

watch(() => props.working, close);
</script>
<template>
    <div class="studio-sidebar-footer">
        <details ref="menu" class="studio-user-menu" @keydown.esc.stop="close">
            <summary
                :title="collapsed?name:undefined"
                :aria-disabled="working||!interactive"
                @click="(working||!interactive)&&$event.preventDefault()"
            >
                <span class="studio-user-avatar" aria-hidden="true">{{initials(name)}}</span>
                <span v-if="!collapsed" class="studio-user-copy">
                    <strong>{{name||'No signed-in user'}}</strong>
                    <span>{{role||'Agency member'}}</span>
                </span>
                <AppIcon v-if="!collapsed" name="chevron"/>
                <span class="sr-only">Workspace actions for {{name}}</span>
            </summary>
            <div class="studio-user-actions">
                <UiButton variant="ghost" :disabled="working||!interactive" @click="close();$emit('switch-agency')"><AppIcon name="switch"/>Switch agency</UiButton>
                <UiButton variant="ghost" :disabled="working||!interactive" @click="close();$emit('logout')"><AppIcon name="logout"/>Logout</UiButton>
            </div>
        </details>
    </div>
</template>
