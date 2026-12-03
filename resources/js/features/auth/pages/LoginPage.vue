<script setup>
import { reactive, ref, useTemplateRef, onBeforeUnmount } from 'vue';
import PixeraBrand from '../../../components/layout/PixeraBrand.vue';
import TextInput from '../../../components/ui/TextInput.vue';
import PasswordInput from '../../../components/ui/PasswordInput.vue';
import UiButton from '../../../components/ui/UiButton.vue';
import AppIcon from '../../../components/ui/AppIcon.vue';
import { validateSignIn } from '../validateSignIn.js';

const email = ref('');
const password = ref('');
const errors = reactive({ email: '', password: '' });
const notice = ref('');
const emailInput = useTemplateRef('emailInput');
const passwordInput = useTemplateRef('passwordInput');
function submit() {
    notice.value = '';
    Object.assign(errors, validateSignIn(email.value, password.value));
    if (errors.email || errors.password) {
        (errors.email ? emailInput.value : passwordInput.value)?.focus();
        return;
    }
    password.value = '';
    notice.value = 'Authentication is not connected yet. Your credentials have not been sent or saved.';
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
                <div class="connection-note"><AppIcon name="info" /><p>Authentication is not connected yet.<br /><span>You can explore the sign-in form while setup continues.</span></p></div>
                <form novalidate @submit.prevent="submit" aria-label="Pixera sign in">
                    <TextInput id="email" ref="emailInput" v-model="email" label="Email address" type="email" autocomplete="username" inputmode="email" autocapitalize="none" spellcheck="false" placeholder="you@yourstudio.com" required :error="errors.email" @input="errors.email = ''; notice = ''" />
                    <PasswordInput id="password" ref="passwordInput" v-model="password" placeholder="Enter your password" required :error="errors.password" @input="errors.password = ''; notice = ''" />
                    <p class="form-notice" role="status" aria-live="polite">{{ notice }}</p>
                    <UiButton type="submit" class="sign-in-button">Sign in to your studio<AppIcon name="arrow" /></UiButton>
                </form>
                <div class="session-note"><AppIcon name="lock" /><span>Your workspace. Your creative world.</span></div>
            </div>
            <footer class="login-footer"><span>© {{ new Date().getFullYear() }} Pixera</span><span>A home for your studio.</span></footer>
        </section>
    </main>
</template>
