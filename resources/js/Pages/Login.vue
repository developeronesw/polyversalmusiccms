<script setup lang="ts">
import { useForm, usePage, Link } from '@inertiajs/vue3'
defineProps<{site:{name?:string,logo?:string,login_art?:string}}>()
const f=useForm({identity:'',password:'',remember:false})
const page=usePage()
</script>
<template>
<main class="pv-login">
<section class="pv-login-art" :style="site.login_art ? {backgroundImage:'linear-gradient(90deg,#14090caa,#120a0c25),linear-gradient(0deg,#11090ef5,transparent 85%),url(/branding/login-art)'} : {}">
<div class="pv-brand"><img v-if="site.logo" src="/branding/logo" alt="Label logo"><span v-else>{{site.name||'Polyversal Music'}}</span></div>
<div class="pv-login-copy"><p class="pv-eyebrow">Private label workspace</p><h1>Behind<br>the sound<span>.</span></h1><p>One place to manage the music, the artists and<br class="hidden lg:block"> the business behind {{site.name||'Polyversal'}}.</p><small>{{site.name||'Polyversal Music'}} / Label Control</small></div>
</section>
<section class="pv-login-side"><form @submit.prevent="f.post('/login',{onFinish:()=>f.reset('password')})" class="pv-login-form">
<p class="pv-eyebrow">Label Control / 01</p><h2>Welcome back.</h2><p class="text-[#aaa0aa] mb-7">Sign in to your private workspace.</p>
<p v-if="page.props.flash" role="status" class="panel text-gold">{{page.props.flash}}</p>
<label class="field">Email address or username<input v-model="f.identity" required autocomplete="username"></label>
<label class="field">Password<input v-model="f.password" required type="password" autocomplete="current-password"></label>
<p v-if="f.errors.identity" class="text-red-300 text-sm" role="alert">{{f.errors.identity}}</p>
<div class="flex items-center justify-between gap-2 text-xs"><label class="flex items-center gap-2 text-[#ccc2c9]"><input v-model="f.remember" type="checkbox"> Remember me</label><Link href="/forgot-password" class="text-gold">Forgot password?</Link></div>
<button class="btn w-full justify-between" :disabled="f.processing"><span>{{f.processing?'Signing in…':'Sign in to Label Control'}}</span><span aria-hidden="true">→</span></button>
<p class="text-xs text-[#aaa0aa] mt-3">◇ &nbsp; New listener? <Link href="/register" class="text-gold">Create an account</Link>.</p>
</form><footer><span>© {{site.name||'Polyversal Music'}}</span><span>Private administration</span></footer></section>
</main></template>
