<script setup lang="ts">
import {computed} from 'vue'
import {player} from '../audio/player'
import PublicLayout from '../Layouts/PublicLayout.vue'
import {Link} from '@inertiajs/vue3'
defineOptions({layout:PublicLayout})
const props=defineProps<{release:{id:number,title:string,artist_name:string,artist_slug:string,artwork_id:number|null,description:string|null,kind:string},tracks:{id:number,title:string,position:number,duration_ms:number,preview_duration_ms:number,waveform:number[]}[]}>()
const queue=computed(()=>props.tracks.map(t=>({id:t.id,title:t.title,artist:props.release.artist_name,artworkId:props.release.artwork_id,previewMs:t.preview_duration_ms,waveform:t.waveform})))
function play(id:number){player.startQueue(queue.value,id)}
</script>
<template><main class="pm-inner"><Link href="/music" class="text-gold">← Music</Link><div class="pm-profile"><div class="pm-artwork"><img v-if="release.artwork_id" :src="'/artwork/'+release.artwork_id" :alt="release.title"></div><section><p class="pm-kicker">{{release.kind}}</p><h1>{{release.title}}</h1><Link :href="'/artists/'+release.artist_slug" class="text-gold">{{release.artist_name}}</Link><p v-if="release.description" class="pm-bio">{{release.description}}</p><p class="pm-sub mt-6">Free previews · up to 45 seconds per track</p><button v-if="tracks.length" class="pm-gold-button mb-3" @click="play(tracks[0]!.id)">▶ Play release previews</button><article v-for="t in tracks" :key="t.id" class="p-4 border-b border-white/10"><button class="flex w-full items-center gap-3 text-left" :aria-label="'Play preview: '+t.title" @click="play(t.id)"><span class="text-gold">{{player.state.current?.id===t.id&&player.state.playing?'Ⅱ':'▶'}}</span><strong class="flex-1">{{t.position}}. {{t.title}}</strong><small class="text-white/60">{{Math.floor(t.preview_duration_ms/1000)}}s</small></button></article></section></div></main></template>