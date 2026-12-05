<script setup lang="ts">
import { Link,useForm,usePage } from '@inertiajs/vue3'
defineProps<{verified:boolean}>()
const f=useForm({})
const page=usePage()
</script><template><main class="mx-auto max-w-lg p-6 py-20"><p class="pv-eyebrow">Polyversal / Account security</p><h1 class="text-3xl my-5">{{verified?'Email verified':'Verify your email'}}</h1><section class="panel grid gap-4"><p>{{verified?'Your email address is confirmed.':'Send a verification message to confirm ownership of your account email.'}}</p><p v-if="page.props.flash" class="text-gold">{{page.props.flash}}</p><button v-if="!verified" class="btn" :disabled="f.processing" @click="f.post('/verify-email/send')">Send verification email</button><Link :href="(page.props.auth as {roles?:string[]}|null)?.roles?.some(r=>['owner','administrator','moderator','artist','producer'].includes(r))?'/security':'/account'" class="text-gold">Account security</Link><Link href="/" class="text-gold">Return to website</Link></section></main></template>
