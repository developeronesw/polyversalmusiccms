<script setup lang="ts">
import { Link, useForm } from '@inertiajs/vue3'
defineProps<{version:string,result?:{status:string,version?:string,message:string}|null}>()
const f=useForm({})
</script>
<template><main class="mx-auto max-w-2xl p-6"><Link href="/admin" class="text-gold">← Label Control</Link><h1 class="text-3xl my-6">Software Updates</h1><section class="panel grid gap-4"><p>Installed: <strong>{{version}}</strong></p><p class="text-sm text-white/60">Official repository: developeronesw/polyversalmusiccms</p><button class="btn" :disabled="f.processing" @click="f.post('/admin/updates/check')">Check for updates</button><div v-if="result"><p class="text-gold">{{result.status}} {{result.version}}</p><p>{{result.message}}</p></div><p class="text-sm text-white/60">Installing packages is disabled until signatures, staging, backups and recovery have been implemented and verified.</p></section></main></template>
