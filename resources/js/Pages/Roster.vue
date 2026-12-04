<script setup lang="ts">
import PublicLayout from '../Layouts/PublicLayout.vue'
import ArtistCard from '../Components/ArtistCard.vue'
import {Link} from '@inertiajs/vue3'
defineOptions({layout:PublicLayout})
defineProps<{artists:{data:{id:number,name:string,slug:string,genre:string|null,artwork_id:number|null}[],prev_page_url:string|null,next_page_url:string|null}}>()
</script>
<template><main class="pm-inner"><p class="pm-kicker">Polyversal / Roster</p><h1>Behind the sound.</h1><p class="pm-sub">Meet our artists.</p><div class="pm-roster-grid"><ArtistCard v-for="a in artists.data" :key="a.id" :artist="a"/></div><div v-if="!artists.data.length" class="pm-empty">Our artist roster is coming soon.</div><nav class="flex gap-5 mt-6 text-gold"><Link v-if="artists.prev_page_url" :href="artists.prev_page_url">← Previous</Link><Link v-if="artists.next_page_url" :href="artists.next_page_url">Next →</Link></nav></main></template>
