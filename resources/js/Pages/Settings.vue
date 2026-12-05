<script setup lang="ts">
import { useForm, Link, usePage } from '@inertiajs/vue3'
const props=defineProps<{site:{name?:string,timezone?:string,currency?:string,logo?:string,login_art?:string},smtp:{configured:boolean}}>()
const f=useForm({name:props.site.name??'',timezone:props.site.timezone??'America/New_York',currency:props.site.currency??'USD',logo:null as File|null,login_art:null as File|null})
const page=usePage()
function art(e:Event){f.login_art=(e.target as HTMLInputElement).files?.[0]??null}
function logo(e:Event){f.logo=(e.target as HTMLInputElement).files?.[0]??null}
</script>
<template><main class="mx-auto max-w-3xl p-6"><Link href="/admin" class="text-gold">← Label Control</Link><h1 class="text-3xl my-6">Global Settings</h1><form class="grid gap-5" @submit.prevent="f.post('/admin/settings',{forceFormData:true,onSuccess:()=>f.reset('logo','login_art')})">
<section class="panel grid gap-4"><h2 class="text-xl font-semibold">General &amp; Branding</h2><label class="field">Site name<input v-model="f.name" required></label><label class="field">Timezone (IANA)<input v-model="f.timezone" required></label><label class="field">Currency<select v-model="f.currency"><option v-for="c in ['USD','CAD','GBP','EUR']" :key="c">{{c}}</option></select></label><img v-if="site.logo" src="/branding/logo" alt="Current logo" class="h-24 w-auto object-contain justify-self-start"><label class="field">Replace logo<input type="file" accept="image/jpeg,image/png,image/webp" @change="logo"></label><label class="field">Login and campaign background artwork<input type="file" accept="image/jpeg,image/png,image/webp" @change="art"></label><p class="text-xs text-white/60">Select the approved Marq Vell campaign background to match the locked design.</p></section>
<section v-if="(page.props.auth as {role?:string}|null)?.role==='owner'" class="panel grid gap-3"><h2 class="text-xl">Integrations</h2><Link href="/admin/settings/payments" class="text-gold">Stripe payment settings →</Link><Link href="/admin/settings/email" class="text-gold">SMTP email settings · {{smtp.configured?'Configured':'Not configured'}} →</Link></section>
<p v-if="page.props.flash" class="text-gold">{{page.props.flash}}</p><p v-for="(e,k) in f.errors" :key="k" class="text-red-300">{{e}}</p><button class="btn" :disabled="f.processing">Save settings</button></form></main></template>
