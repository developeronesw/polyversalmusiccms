<script setup lang="ts">
import {Link} from '@inertiajs/vue3'
defineProps<{artist:{id:number,name:string,slug:string,genre:string|null,artwork_id:number|null}}>()
</script>
<template><Link :href="'/artists/'+artist.slug" class="pm-artist"><div class="pm-artwork"><img v-if="artist.artwork_id" :src="'/artwork/'+artist.artwork_id" :alt="artist.name" loading="lazy"><span v-else aria-hidden="true">{{artist.name.charAt(0)}}</span></div><div class="pm-artist-copy"><strong>{{artist.name}}</strong><small>{{artist.genre||'Polyversal Music'}}</small></div></Link></template>
