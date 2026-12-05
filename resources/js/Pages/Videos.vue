<script setup lang="ts">
import PublicLayout from '../Layouts/PublicLayout.vue'
import YouTubeVideo from '../Components/YouTubeVideo.vue'
import {Link} from '@inertiajs/vue3'
defineOptions({layout:PublicLayout})
type Video={id:number,title:string,youtube_id:string,description:string|null,artist_name:string,artist_slug:string}
defineProps<{videos:{data:Video[],prev_page_url:string|null,next_page_url:string|null}}>()
</script>
<template><main class="pm-inner"><p class="pm-kicker">Polyversal / Videos</p><h1>Experience the vision.</h1><div class="grid gap-5 md:grid-cols-2"><article v-for="v in videos.data" :key="v.id" class="panel"><YouTubeVideo :video="v"/><h2 class="text-xl mt-3">{{v.title}}</h2><Link :href="'/artists/'+v.artist_slug" class="text-gold">{{v.artist_name}}</Link><p v-if="v.description" class="pm-sub mt-2 whitespace-pre-wrap">{{v.description}}</p></article></div><p v-if="!videos.data.length" class="pm-empty">Video premieres coming soon.</p><nav class="flex gap-5 mt-6 text-gold"><Link v-if="videos.prev_page_url" :href="videos.prev_page_url">Previous</Link><Link v-if="videos.next_page_url" :href="videos.next_page_url">Next</Link></nav></main></template>
