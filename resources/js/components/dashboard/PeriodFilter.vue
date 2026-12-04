<script setup>
import { summaryPeriods } from '../../features/dashboard/dashboardPresentation.js';

defineProps({ modelValue: { type: String, default: 'Monthly' } });
defineEmits(['update:modelValue']);
</script>
<template>
    <fieldset class="studio-period-filter">
        <legend class="sr-only">Studio Summary period</legend>
        <label v-for="period in summaryPeriods" :key="period" :class="{'is-selected':modelValue===period}">
            <input
                type="radio"
                name="studio-summary-period"
                :value="period"
                :checked="modelValue===period"
                @change="$emit('update:modelValue',period)"
            />
            <span>{{period}}</span>
        </label>
    </fieldset>
</template>
