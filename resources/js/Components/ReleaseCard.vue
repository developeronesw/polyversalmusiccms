<script setup lang="ts">
import {Link} from '@inertiajs/vue3'
defineProps<{release:{id:number,title:string,slug:string,kind:string,artwork_id:number|null,artist_name:string,artist_slug:string}}>()
</script>
<template><Link :href="'/music/'+release.artist_slug+'/'+release.slug" class="pm-artist"><div class="pm-artwork"><img v-if="release.artwork_id" :src="'/artwork/'+release.artwork_id" :alt="release.title" loading="lazy"><span v-else>♪</span></div><div class="pm-artist-copy"><strong>{{release.title}}</strong><small>{{release.artist_name}} · {{release.kind}}</small></div></Link></template>