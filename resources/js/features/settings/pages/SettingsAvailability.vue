<script setup>
import UiCard from '../../../components/ui/UiCard.vue';
defineProps({ tab: Object });
const descriptions = {
    plan: 'Plans and billing are unavailable. No subscription or billing changes can be made here.',
    referrals: 'Studio referrals are unavailable. Referral links and rewards have not been configured.',
    'google-drive': 'Google Drive is unavailable. Pixera is not requesting access to your Google account.',
    import: 'Excel import is unavailable. Workbook uploads and processing are disabled.',
    'ai-assistant': 'The AI Assistant is unavailable. No information is sent to an AI provider from Settings.',
};
</script>

<template>
    <UiCard><h3>{{ tab.label }}</h3><p>{{ descriptions[tab.key] }}</p></UiCard>
</template>
