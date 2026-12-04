<script setup lang="ts">
import { Link } from '@inertiajs/vue3'
defineProps<{site:{name?:string,logo?:string}}>()
</script><template><main class="min-h-screen grid place-items-center p-8"><div class="text-center"><img v-if="site.logo" src="/branding/logo" alt="Label logo" class="h-28 mx-auto mb-6"><p class="tracking-[.4em] uppercase text-gold">{{site.name||'Polyversal Music'}}</p><h1 class="text-5xl font-serif my-5">The label is taking shape.</h1><p class="text-white/60 mb-6">Phase 1 installation foundation. Approved public UI integration is pending.</p><Link href="/login" class="btn">Sign in</Link></div></main></template>
