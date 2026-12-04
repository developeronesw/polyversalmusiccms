<script setup lang="ts">
import PublicLayout from '../Layouts/PublicLayout.vue'
import {Link} from '@inertiajs/vue3'
defineOptions({layout:PublicLayout})
defineProps<{artist:{name:string,genre:string|null,bio:string|null,kind:string,artwork_id:number|null}}>()
</script>
<template><main class="pm-inner"><Link href="/artists" class="text-gold text-sm">← Our roster</Link><div class="pm-profile"><div class="pm-artwork"><img v-if="artist.artwork_id" :src="'/artwork/'+artist.artwork_id" :alt="artist.name"><span v-else>{{artist.name.charAt(0)}}</span></div><section><p class="pm-kicker">{{artist.genre||'Polyversal artist'}}</p><h1>{{artist.name}}</h1><p v-if="artist.kind==='ai'" class="text-xs tracking-widest uppercase text-gold">Label-managed AI artist</p><p v-if="artist.bio" class="pm-bio">{{artist.bio}}</p><p v-else class="pm-sub">Artist biography coming soon.</p><div class="pm-section-head mt-8"><h2>Music</h2></div><div class="pm-empty">Releases coming soon.</div></section></div></main></template>
