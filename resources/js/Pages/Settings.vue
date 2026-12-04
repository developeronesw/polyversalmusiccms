<script setup lang="ts">
import { useForm, Link, usePage } from '@inertiajs/vue3'
const props=defineProps<{site:{name?:string,timezone?:string,currency?:string}}>()
const f=useForm({name:props.site.name??'',timezone:props.site.timezone??'America/New_York',currency:props.site.currency??'USD'})
const page=usePage()
</script>
<template><main class="mx-auto max-w-2xl p-6"><Link href="/admin" class="text-gold">← Label Control</Link><h1 class="text-3xl my-6">Global Settings</h1><form class="panel grid gap-4" @submit.prevent="f.post('/admin/settings')"><label class="field">Site name<input v-model="f.name" required></label><label class="field">Timezone<input v-model="f.timezone" required></label><label class="field">Currency<select v-model="f.currency"><option v-for="c in ['USD','CAD','GBP','EUR']" :key="c">{{c}}</option></select></label><p v-if="page.props.flash" class="text-gold">{{page.props.flash}}</p><p v-for="(e,k) in f.errors" :key="k" class="text-red-300">{{e}}</p><button class="btn" :disabled="f.processing">Save settings</button></form></main></template>
