<script setup>
import { reactive, ref } from 'vue';
import PixeraBrand from '../../../components/layout/PixeraBrand.vue';
import TextInput from '../../../components/ui/TextInput.vue';
import PasswordInput from '../../../components/ui/PasswordInput.vue';
import UiButton from '../../../components/ui/UiButton.vue';
import AppIcon from '../../../components/ui/AppIcon.vue';
import { validateRegistration } from '../validateRegistration.js';
const props = defineProps({ api: { type: Object, required: true }, runtimeEnabled: Boolean });
const emit = defineEmits(['registered', 'navigate']);
const form = reactive({ full_name: '', agency_name: '', email: '', phone: '', password: '', password_confirmation: '' });
const errors = ref({});
const message = ref('');
const busy = ref(false);
async function submit() {
    if (busy.value) return;
    errors.value = validateRegistration(form);
    message.value = '';
    if (Object.keys(errors.value).length) {
        document.getElementById(`register-${Object.keys(errors.value)[0]}`)?.focus();
        return;
    }
    busy.value = true;
    try {
        await props.api.register({ ...form, phone: form.phone || null });
        emit('registered');
    } catch (error) {
        message.value = error.message;
        errors.value = Object.fromEntries(Object.entries(error.fields || {}).map(([key, value]) => [key, Array.isArray(value) ? value[0] : value]));
    } finally {
        form.password = '';
        form.password_confirmation = '';
        busy.value = false;
    }
}
</script>

<template>
    <main class="login-page registration-page">
        <section class="brand-panel" aria-labelledby="register-brand-heading">
            <PixeraBrand light />
            <div class="brand-story"><p class="eyebrow">MAKE SPACE FOR YOUR NEXT CHAPTER</p><h1 id="register-brand-heading">Your studio.<br />A clearer<br /><span>perspective.</span></h1><p class="brand-description">Bring the business behind your photography into one considered workspace. Create your studio account to get started.</p></div>
            <p class="brand-footer"><span class="tiny-line"></span> Made for the business behind the lens.</p>
        </section>
        <section class="login-panel" aria-labelledby="registration-heading">
            <div class="mobile-brand"><PixeraBrand /></div>
            <div class="login-content registration-content"><p class="section-label">YOUR STUDIO STARTS HERE</p><h2 id="registration-heading">Create your account<span>.</span></h2><p class="login-intro">A new workspace for the work you love.</p>
                <p v-if="!runtimeEnabled" class="connection-note">Registration is awaiting database activation. Your details will not be sent until activation.</p>
                <form novalidate @submit.prevent="submit" :aria-busy="busy" aria-label="Create a Pixera studio account">
                    <TextInput id="register-full_name" v-model="form.full_name" label="Full name" autocomplete="name" required :error="errors.full_name" :disabled="busy" />
                    <TextInput id="register-agency_name" v-model="form.agency_name" label="Studio / Agency name" autocomplete="organization" required :error="errors.agency_name" :disabled="busy" />
                    <TextInput id="register-email" v-model="form.email" label="Email address" type="email" autocomplete="email" autocapitalize="none" spellcheck="false" required :error="errors.email" :disabled="busy" />
                    <TextInput id="register-phone" v-model="form.phone" label="Phone number (optional)" type="tel" autocomplete="tel" :error="errors.phone" :disabled="busy" />
                    <PasswordInput id="register-password" v-model="form.password" autocomplete="new-password" required :error="errors.password" :disabled="busy" />
                    <p class="muted password-help">Use at least 12 characters, up to 72 bytes. Email ownership is not verified by account creation.</p>
                    <PasswordInput id="register-password_confirmation" v-model="form.password_confirmation" label="Confirm password" autocomplete="new-password" required :error="errors.password_confirmation" :disabled="busy" />
                    <p v-if="message" class="error-callout" role="alert">{{ message }}</p>
                    <UiButton type="submit" :loading="busy" class="sign-in-button">{{ busy ? 'Creating your account…' : 'Create account' }}<AppIcon name="arrow" /></UiButton>
                </form>
                <p class="auth-navigation">Already have an account? <a href="/login" @click.prevent="emit('navigate', '/login')">Sign in</a></p>
            </div>
        </section>
    </main>
</template>
