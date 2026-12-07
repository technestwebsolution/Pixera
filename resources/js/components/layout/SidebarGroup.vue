<script setup>
import AppIcon from '../ui/AppIcon.vue';
import UiButton from '../ui/UiButton.vue';
import { isStudioRouteActive } from './studioNavigation.js';

defineProps({
    group: Object, expanded: Boolean, collapsed: Boolean, currentPath: String, working: Boolean,
});
defineEmits(['toggle', 'navigate']);
</script>
<template>
    <section class="studio-nav-group">
        <UiButton
            variant="ghost"
            type="button"
            class="studio-group-toggle"
            :aria-expanded="expanded"
            :aria-controls="'studio-group-'+group.label"
            :title="collapsed?group.label:undefined"
            @click="$emit('toggle')"
        >
            <span v-if="!collapsed">{{group.label}}</span>
            <span v-else class="studio-group-abbreviation" aria-hidden="true">{{group.label==='AI'?'AI':group.label.slice(0,1)}}</span>
            <AppIcon v-if="!collapsed" name="chevron" :class="{'is-collapsed':!expanded}"/>
            <span v-if="collapsed" class="sr-only">{{group.label}}</span>
        </UiButton>
        <div v-show="expanded" :id="'studio-group-'+group.label">
            <span
                v-for="link in group.items"
                :key="link.label"
                class="studio-nav-row"
                :title="collapsed?link.label+(!link.path?' — Coming Soon':''):undefined"
            >
                <UiButton
                    variant="ghost"
                    type="button"
                    class="studio-nav-link"
                    :class="{'is-active':isStudioRouteActive(link,currentPath)}"
                    :aria-current="isStudioRouteActive(link,currentPath)?'page':undefined"
                    :disabled="!link.path||working"
                    :aria-label="collapsed?link.label+(!link.path?' — Coming Soon':''):undefined"
                    @click="$emit('navigate',link.path)"
                >
                    <AppIcon :name="link.icon"/>
                    <span v-if="!collapsed" class="studio-nav-text">{{link.label}}</span>
                    <span v-if="!link.path&&!collapsed" class="studio-coming-soon">Coming Soon</span>
                </UiButton>
            </span>
        </div>
    </section>
</template>
