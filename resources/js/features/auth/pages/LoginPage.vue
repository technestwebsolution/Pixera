<script setup>
import { reactive, ref, useTemplateRef, onBeforeUnmount } from 'vue';
import PixeraBrand from '../../../components/layout/PixeraBrand.vue';
import TextInput from '../../../components/ui/TextInput.vue';
import PasswordInput from '../../../components/ui/PasswordInput.vue';
import UiButton from '../../../components/ui/UiButton.vue';
import AppIcon from '../../../components/ui/AppIcon.vue';
import { validateSignIn } from '../validateSignIn.js';
const props = defineProps({ api: { type: Object, required: true }, runtimeEnabled: Boolean, lifecycleEnabled: Boolean, notice: { type: String, default: '' }, serviceError: { type: String, default: '' } });
const emit = defineEmits(['authenticated', 'navigate']);
const email = ref('');
const password = ref('');
const errors = reactive({ email: '', password: '' });
const message = ref('');
const busy = ref(false);
const emailInput = useTemplateRef('emailInput');
const passwordInput = useTemplateRef('passwordInput');
async function submit() {
    if (busy.value) return;
    message.value = '';
    Object.assign(errors, validateSignIn(email.value, password.value));
    if (errors.email || errors.password) {
        (errors.email ? emailInput.value : passwordInput.value)?.focus();
        return;
    }
    busy.value = true;
    try {
        const response = await props.api.login(email.value, password.value);
        emit('authenticated', response.data.user);
    } catch (failure) {
        message.value = failure.message;
        for (const key of ['email', 'password']) {
            if (failure.fields?.[key]) errors[key] = failure.fields[key][0];
        }
    } finally { password.value = ''; busy.value = false; }
}
onBeforeUnmount(() => { password.value = ''; });
</script>
<template>
    <main class="login-page">
        <section class="brand-panel" aria-labelledby="brand-heading">
            <PixeraBrand light />
            <div class="brand-story"><p class="eyebrow">YOUR CREATIVITY. BEAUTIFULLY ORGANIZED.</p><h1 id="brand-heading">Focus on the<br />moments.<br /><span>We’ll frame the rest.</span></h1><p class="brand-description">A considered workspace for your photography studio. Bring your people, projects and creative work into focus.</p></div>
            <div class="studio-art" aria-hidden="true"><div class="orbit orbit-one"></div><div class="orbit orbit-two"></div><div class="photo-frame frame-back"><div class="abstract-photo photo-dune"><span class="sun"></span><span class="dune"></span></div><span class="photo-caption">A different perspective.</span></div><div class="photo-frame frame-front"><div class="abstract-photo photo-arch"><span class="arch"></span><span class="light-beam"></span></div><div class="photo-meta"><span>THE ART OF EVERYDAY</span><span>01 / 02</span></div></div><span class="art-spark">✳</span></div>
            <p class="brand-footer"><span class="tiny-line"></span> Made for the business behind the lens.</p>
        </section>
        <section class="login-panel" aria-labelledby="login-heading">
            <div class="mobile-brand"><PixeraBrand /></div>
            <div class="login-content"><span class="section-label"><span></span> YOUR STUDIO STARTS HERE</span><h2 id="login-heading">Welcome back<span>.</span></h2><p class="login-intro">A little less admin. A lot more creating.<br />Sign in to your Pixera workspace.</p>
                <div v-if="!runtimeEnabled" class="connection-note"><AppIcon name="info" /><p>Sign-in is awaiting database activation.<br /><span>Your credentials will not be sent until activation.</span></p></div>
                <form novalidate @submit.prevent="submit" aria-label="Pixera sign in" :aria-busy="busy">
                    <TextInput id="email" ref="emailInput" v-model="email" label="Email address" type="email" autocomplete="username" inputmode="email" autocapitalize="none" spellcheck="false" placeholder="you@yourstudio.com" required :error="errors.email" :disabled="busy" @input="errors.email = ''; message = ''" />
                    <PasswordInput id="password" ref="passwordInput" v-model="password" placeholder="Enter your password" required :error="errors.password" :disabled="busy" @input="errors.password = ''; message = ''" />
                    <p class="form-notice" role="status" aria-live="polite">{{ message || notice || serviceError }}</p>
                    <UiButton type="submit" :loading="busy" class="sign-in-button">{{ busy ? 'Signing in…' : 'Sign in to your studio' }}<AppIcon name="arrow" /></UiButton>
                </form>
                <p v-if="lifecycleEnabled" class="auth-navigation"><a href="/forgot-password" @click.prevent="emit('navigate','/forgot-password')">Forgot password?</a> · <a href="/verify-email" @click.prevent="emit('navigate','/verify-email')">Verify email</a></p><p class="auth-navigation">New to Pixera? <a href="/register" @click.prevent="emit('navigate', '/register')">Create your studio account</a></p>
                <div class="session-note"><AppIcon name="lock" /><span>Your workspace. Your creative world.</span></div>
            </div>
            <footer class="login-footer"><span>© {{ new Date().getFullYear() }} Pixera</span><span>A home for your studio.</span></footer>
        </section>
    </main>
</template>
