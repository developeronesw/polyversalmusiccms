<script setup lang="ts">
import YouTubeVideo from '../Components/YouTubeVideo.vue'
import PublicLayout from '../Layouts/PublicLayout.vue'
import ReleaseCard from '../Components/ReleaseCard.vue'
import ArtistCard from '../Components/ArtistCard.vue'
import {Link} from '@inertiajs/vue3'
import {computed,ref,watch} from 'vue'
defineOptions({layout:PublicLayout})
type Artist={id:number,name:string,slug:string,genre:string|null,bio:string|null,artwork_id:number|null}
const props=defineProps<{site:{name?:string,logo?:string},artists:Artist[],featuredVideo:{id:number,title:string,youtube_id:string}|null,slides:{key:string,name:string,kicker:string,description:string,artwork_id:number|null,url:string,cta:string}[],releases:{id:number,title:string,slug:string,kind:string,artwork_id:number|null,artist_name:string,artist_slug:string}[]}>()
const index=ref(0)
const slides=computed(()=>props.slides)
const current=computed(()=>slides.value[index.value]||null)
watch(slides,()=>{if(index.value>=slides.value.length)index.value=0})
function next(delta:number){if(slides.value.length)index.value=(index.value+delta+slides.value.length)%slides.value.length}
</script>
<template>
<main>
<section class="pm-hero" :style="current?.artwork_id?{backgroundImage:'linear-gradient(90deg,#100a0def 0%,#100a0db0 33%,#100a0d22 100%),url(/artwork/'+current.artwork_id+')'}:{}">
<div class="pm-hero-content"><p class="pm-kicker">{{site.name||'Polyversal Music'}} presents</p><p v-if="current" class="pm-hero-artist">{{current.kicker}}</p><h1>{{current?.name||'Music. Culture. Connection.'}}</h1><p>{{current?current.description:'Discover the artists and music behind our independent label.'}}</p><Link v-if="current" :href="current.url" class="pm-gold-button">{{current.cta}} →</Link><Link v-else href="/artists" class="pm-gold-button">Explore our roster →</Link></div>
<template v-if="slides.length>1"><button class="pm-arrow prev" aria-label="Previous artist" @click="next(-1)">‹</button><button class="pm-arrow next" aria-label="Next artist" @click="next(1)">›</button><div class="pm-dots"><button v-for="(a,i) in slides" :key="a.key" :aria-label="'Show '+a.name" :aria-pressed="i===index" :class="{active:i===index}" @click="index=i"></button></div></template>
</section>
<div class="pm-body">
<section id="music"><div class="pm-section-head"><h2>Featured releases</h2></div><div v-if="releases.length" class="pm-roster-grid"><ReleaseCard v-for="r in releases" :key="r.id" :release="r"/></div><div v-else class="pm-empty">New music is on the way.</div><Link href="/music" class="text-gold inline-block mt-3">View all music →</Link></section>
<div class="pm-discover"><section><div class="pm-section-head"><h2>Our roster</h2><Link href="/artists" aria-label="View all artists">→</Link></div><p class="pm-sub">Meet the artists behind the sound.</p><div v-if="artists.length" class="pm-roster-mini"><ArtistCard v-for="a in artists.slice(0,3)" :key="a.id" :artist="a"/></div><div v-else class="pm-empty">Our roster is coming soon.</div></section>
<section id="videos"><div class="pm-section-head"><h2>Featured video</h2></div><p class="pm-sub">Experience the vision.</p><YouTubeVideo v-if="featuredVideo" :video="featuredVideo"/><div v-else class="pm-empty pm-feature">Video premieres coming soon.</div><Link href="/videos" class="text-gold inline-block mt-2">All videos →</Link></section>
<section id="store"><div class="pm-section-head"><h2>Exclusive merch drops</h2></div><p class="pm-sub">Label-first collections. Limited runs.</p><div class="pm-empty pm-feature pm-vault"><span>THE VAULT<br> COLLECTION</span><Link href="/store" class="text-gold">Shop merchandise →</Link></div></section></div>
</div>
<section class="pm-pass" id="stream-pass"><div><p class="pm-kicker">Stream Pass</p><h2>Go deeper with Polyversal.</h2></div><p>Full-length streaming · Download discounts · Exclusive catalog access</p><Link href="/commerce" class="pm-outline">Stream Pass · $9.99/month</Link></section>
</main>
</template>
