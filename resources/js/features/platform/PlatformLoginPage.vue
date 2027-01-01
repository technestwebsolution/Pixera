<script setup>
import {ref,onBeforeUnmount} from 'vue';
import PixeraBrand from '../../components/layout/PixeraBrand.vue';
import TextInput from '../../components/ui/TextInput.vue';
import PasswordInput from '../../components/ui/PasswordInput.vue';
import UiButton from '../../components/ui/UiButton.vue';
import {validateSignIn} from '../auth/validateSignIn.js';
const props=defineProps({enabled:Boolean,busy:Boolean,error:String});
const emit=defineEmits(['submit']);
const email=ref(''),password=ref(''),errors=ref({});
function submit(){errors.value=validateSignIn(email.value,password.value);if(!props.enabled||props.busy||Object.values(errors.value).some(Boolean))return;emit('submit',email.value,password.value);password.value='';}
onBeforeUnmount(()=>password.value='');
</script>
<template><main class="login-page"><section class="brand-panel"><PixeraBrand light/><div class="brand-story"><p class="eyebrow">PLATFORM ADMINISTRATION</p><h1>A clear view.<br/>A secure platform.</h1><p class="brand-description">Manage the Pixera platform through explicitly authorized operations.</p></div></section><section class="sign-in-panel"><div class="sign-in-content"><p class="eyebrow">PIXERA PLATFORM</p><h1>Platform Administration</h1><p class="muted">Sign in with your provisioned platform identity.</p><p v-if="!enabled" role="status" class="form-notice">Platform sign-in is not available yet.</p><p v-if="error" role="alert" class="error-callout">{{error}}</p><form novalidate @submit.prevent="submit"><TextInput id="platform-email" required v-model="email" type="email" label="Email address" autocomplete="username" :error="errors.email"/><PasswordInput id="platform-password" required v-model="password" label="Password" autocomplete="current-password" :error="errors.password"/><UiButton type="submit" :loading="busy" :disabled="!enabled">Sign in to platform</UiButton></form><p class="auth-navigation"><a href="/login">Agency sign-in</a></p></div></section></main></template>
