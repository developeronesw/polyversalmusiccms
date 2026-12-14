<script setup lang="ts">
import {player} from '../audio/player'
import {computed,ref} from 'vue'
import {Link} from '@inertiajs/vue3'
const s=player.state
const queueOpen=ref(false)
const canSeek=computed(()=>!!s.current&&!s.loading&&s.duration>0)
const clock=(value:number)=>Math.floor(value/60)+':'+String(Math.floor(value)%60).padStart(2,'0')
function inputValue(event:Event){return Number((event.target as HTMLInputElement).value)}
function choose(id:number){player.startQueue(s.queue.map(t=>({...t})),id);queueOpen.value=false}
</script>
<template>
<div v-if="s.current" class="pm-player" role="region" aria-label="Continuous music player">
  <div v-if="queueOpen" class="pm-player-queue"><div class="pm-section-head"><h2>Playback queue</h2><button aria-label="Close queue" @click="queueOpen=false">✕</button></div><button v-for="t in s.queue" :key="t.id" :aria-current="s.current.id===t.id?'true':undefined" @click="choose(t.id)" class="pm-player-queue-row">{{t.title}} <small>{{t.artist}}</small></button></div>
  <div class="pm-player-meta"><img v-if="s.current.artworkId" :src="'/artwork/'+s.current.artworkId" alt=""><span v-else class="pm-player-cover">♪</span><div><strong>{{s.current.title}}</strong><small>{{s.current.artist}} · {{s.current.full?'Full stream':'Preview'}}</small></div></div>
  <div class="pm-player-center"><div class="pm-player-controls">
    <button aria-label="Shuffle" :aria-pressed="s.shuffle" :class="{active:s.shuffle}" @click="player.toggleShuffle"><svg viewBox="0 0 24 24"><path d="M3 6h3c5 0 7 12 12 12h3m-4-4 4 4-4 4M3 18h3c5 0 7-12 12-12h3m-4-4 4 4-4 4"/></svg></button>
    <button aria-label="Previous track" @click="player.previous"><svg viewBox="0 0 24 24"><path d="M5 5v14M19 5 7 12l12 7z"/></svg></button>
    <button class="pm-play-button" :aria-label="s.playing||s.loading?'Pause':'Play'" @click="player.toggle"><svg v-if="s.playing||s.loading" viewBox="0 0 24 24"><path d="M9 5v14m6-14v14"/></svg><svg v-else viewBox="0 0 24 24"><path d="M8 5l12 7-12 7z"/></svg></button>
    <button aria-label="Next track" @click="player.next()"><svg viewBox="0 0 24 24"><path d="M19 5v14M5 5l12 7-12 7z"/></svg></button>
    <button :aria-label="'Repeat: '+s.repeat" :aria-pressed="s.repeat!=='off'" :class="{active:s.repeat!=='off'}" @click="player.cycleRepeat"><svg viewBox="0 0 24 24"><path d="M4 11V7h15m-4-4 4 4-4 4M20 13v4H5m4-4-4 4 4 4"/></svg><small v-if="s.repeat==='one'">1</small></button>
  </div><svg v-if="s.current.waveform?.length" class="pm-player-waveform" aria-hidden="true" viewBox="0 0 300 24" preserveAspectRatio="none"><rect v-for="(peak,i) in s.current.waveform" :key="i" :x="i*3" :y="12-Math.max(1,peak*22)/2" width="2" :height="Math.max(1,peak*22)" :class="i/100<s.elapsed/(s.duration||1)?'heard':'unheard'"/></svg><div class="pm-player-progress"><small>{{clock(s.elapsed)}}</small><input aria-label="Playback position" type="range" min="0" :max="s.duration||1" step=".1" :value="s.elapsed" :disabled="!canSeek" @input="player.seek(inputValue($event))"><small>{{clock(s.duration)}}</small></div></div>
  <div class="pm-player-extra"><button aria-label="Show playback queue" :aria-expanded="queueOpen" @click="queueOpen=!queueOpen"><svg viewBox="0 0 24 24"><path d="M4 6h16M4 12h16M4 18h10"/></svg></button><label class="pm-player-volume"><svg viewBox="0 0 24 24" aria-hidden="true"><path d="M3 9v6h4l5 4V5L7 9H3m13-1a6 6 0 0 1 0 8"/></svg><input aria-label="Volume" type="range" min="0" max="1" step=".05" :value="s.volume" @input="player.volume(inputValue($event))"></label><button aria-label="Close player" @click="player.clear();queueOpen=false">✕</button></div>
  <p v-if="s.error" class="pm-player-error" role="alert">{{s.error}}</p>
</div>
<div v-else class="pm-player pm-player-idle" role="region" aria-label="Music player — idle"><div class="pm-player-meta"><span class="pm-player-cover">♪</span><div><strong>Your sound awaits</strong><small>Choose a release to start listening</small></div></div><Link href="/music" class="pm-gold-button">Explore music →</Link></div>
</template>