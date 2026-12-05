<script setup lang="ts">
import {ref,watch} from 'vue'
import {player} from '../audio/player'
const props=defineProps<{video:{youtube_id:string,title:string}}>()
const active=ref(false)
watch(()=>props.video.youtube_id,()=>active.value=false)
function show(){if(!/^[A-Za-z0-9_-]{11}$/.test(props.video.youtube_id))return;player.pause();active.value=true}
</script>
<template><div class="pm-video"><iframe v-if="active" :title="video.title" :src="'https://www.youtube-nocookie.com/embed/'+video.youtube_id+'?autoplay=1&playsinline=1'" referrerpolicy="strict-origin-when-cross-origin" allow="autoplay; encrypted-media; picture-in-picture; fullscreen" allowfullscreen loading="lazy"></iframe><button v-else class="pm-video-start" @click="show"><span class="pm-video-play">▶</span><strong>{{video.title}}</strong><small>Load YouTube video</small></button></div></template>
