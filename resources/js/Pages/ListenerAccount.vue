<script setup lang="ts">
import PublicLayout from '../Layouts/PublicLayout.vue'
import {Link,useForm,usePage} from '@inertiajs/vue3'
defineOptions({layout:PublicLayout})
const props=defineProps<{profile:{name:string,username:string,email:string,email_verified_at:string|null}}>()
const form=useForm({name:props.profile.name})
const page=usePage()
</script>
<template><main class="pm-inner max-w-4xl mx-auto"><p class="pm-kicker">Listener account</p><h1>Your account.</h1><p v-if="page.props.flash" role="status" class="text-gold mb-4">{{page.props.flash}}</p><div class="grid gap-4 md:grid-cols-2"><form class="panel grid gap-3" @submit.prevent="form.post('/account')"><h2 class="text-xl">Profile</h2><label class="field">Display name<input v-model="form.name" required maxlength="120"></label><p class="text-sm">Username: {{profile.username}}</p><p class="text-sm break-all">Email: {{profile.email}}</p><p class="text-sm" :class="profile.email_verified_at?'text-gold':'text-white/60'">{{profile.email_verified_at?'Email verified':'Email verification pending'}}</p><Link v-if="!profile.email_verified_at" href="/verify-email" class="text-gold">Verify email →</Link><p v-for="(e,k) in form.errors" :key="k" class="text-red-300">{{e}}</p><button class="btn" :disabled="form.processing">Save profile</button><Link href="/logout" method="post" as="button" class="text-gold">Sign out</Link></form><section class="panel grid gap-3 self-start"><h2 class="text-xl">Your music</h2><p class="text-sm text-white/60">Stream Pass, purchases and your music collection will be available when commerce launches.</p><Link href="/music" class="pm-gold-button">Explore music</Link><Link href="/forgot-password" class="text-gold">Password recovery</Link></section></div></main></template>
