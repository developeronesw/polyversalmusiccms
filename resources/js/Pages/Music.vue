<script setup lang="ts">
import PublicLayout from '../Layouts/PublicLayout.vue'
import ReleaseCard from '../Components/ReleaseCard.vue'
import {Link} from '@inertiajs/vue3'
defineOptions({layout:PublicLayout})
type Release={id:number,title:string,slug:string,kind:string,artwork_id:number|null,artist_name:string,artist_slug:string}
defineProps<{releases:{data:Release[],prev_page_url:string|null,next_page_url:string|null}}>()
</script>
<template><main class="pm-inner"><p class="pm-kicker">Polyversal / Music</p><Link href="/beats" class="text-gold">Browse beats →</Link><h1>Discover the sound.</h1><div class="pm-roster-grid"><ReleaseCard v-for="r in releases.data" :key="r.id" :release="r"/></div><div v-if="!releases.data.length" class="pm-empty">New releases coming soon.</div><nav class="flex gap-5 mt-6 text-gold"><Link v-if="releases.prev_page_url" :href="releases.prev_page_url">← Previous</Link><Link v-if="releases.next_page_url" :href="releases.next_page_url">Next →</Link></nav></main></template>