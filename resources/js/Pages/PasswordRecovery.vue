<script setup lang="ts">
import {useForm,usePage,Link} from '@inertiajs/vue3'
const props=defineProps<{reset:boolean,token:string,email:string}>()
const page=usePage()
const f=useForm({email:props.email,token:props.token,password:'',password_confirmation:''})
function submit(){f.post(props.reset?'/reset-password':'/forgot-password',{onFinish:()=>f.reset('password','password_confirmation')})}
</script>
<template><main class="mx-auto max-w-lg p-6 py-20"><p class="pv-eyebrow">Polyversal / Account recovery</p><h1 class="text-3xl my-5">{{reset?'Choose a new password':'Recover your account'}}</h1><form class="panel grid gap-4" @submit.prevent="submit"><label class="field">Account email<input v-model="f.email" type="email" required autocomplete="email"></label><template v-if="reset"><label class="field">New password<input v-model="f.password" type="password" minlength="14" maxlength="72" required autocomplete="new-password"></label><label class="field">Confirm password<input v-model="f.password_confirmation" type="password" required autocomplete="new-password"></label></template><p v-if="page.props.flash" class="text-gold">{{page.props.flash}}</p><p v-for="(e,k) in f.errors" :key="k" class="text-red-300">{{e}}</p><button class="btn" :disabled="f.processing">{{reset?'Reset password':'Send reset link'}}</button><Link href="/login" class="text-gold">← Return to login</Link></form></main></template>
