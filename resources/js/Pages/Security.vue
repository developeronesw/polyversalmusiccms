<script setup lang="ts">
import { computed } from 'vue'
import { useForm, Link, usePage } from '@inertiajs/vue3'
defineProps<{enroll:boolean,verified:boolean,secret?:string,recovery:string[]}>()
const page=usePage()
const roles=computed(()=>((page.props.auth as {roles?:string[]}|null)?.roles||[]))
const destination=computed(()=>roles.value.some(r=>['owner','administrator','moderator'].includes(r))?'/admin':roles.value.some(r=>['artist','producer'].includes(r))?'/artist':'/onboarding')
const f=useForm({code:'',password:''})
</script>
<template><main class="mx-auto max-w-xl p-6 py-16"><p class="pv-eyebrow">Label Control / Secure access</p><h1 class="text-3xl my-5">{{verified?'Access verified':enroll?'Set up your authenticator':'Verify your identity'}}</h1>
<section v-if="verified" class="panel grid gap-4"><p v-if="recovery.length">Save these single-use recovery codes in a secure offline location. They are shown only once.</p><div v-if="recovery.length" class="grid sm:grid-cols-2 gap-2"><code v-for="c in recovery" :key="c" class="p-2 bg-black/30 break-all">{{c}}</code></div><Link :href="destination" class="btn">Continue to workspace</Link></section>
<form v-else class="panel grid gap-4" @submit.prevent="f.post('/security/verify',{onFinish:()=>f.reset('code','password')})"><template v-if="enroll"><p class="text-sm text-white/70">Add a new time-based account in your authenticator app with SHA-1, six digits and a 30-second period. Enter this key manually.</p><code class="block p-3 bg-black/30 break-all select-all">{{secret}}</code><label class="field">Confirm account password<input v-model="f.password" type="password" autocomplete="current-password" required></label></template><label class="field">{{enroll?'Authenticator code':'Authenticator or recovery code'}}<input v-model="f.code" autocomplete="one-time-code" required></label><p v-for="(e,k) in f.errors" :key="k" class="text-red-300">{{e}}</p><button class="btn" :disabled="f.processing">Verify</button></form><Link href="/logout" method="post" as="button" class="mt-5 text-gold">Sign out</Link></main></template>
