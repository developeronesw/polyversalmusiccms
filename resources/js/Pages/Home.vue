<script setup lang="ts">
import YouTubeVideo from '../Components/YouTubeVideo.vue'
import PublicLayout from '../Layouts/PublicLayout.vue'
import ReleaseCard from '../Components/ReleaseCard.vue'
import ArtistCard from '../Components/ArtistCard.vue'
import {Link} from '@inertiajs/vue3'
import {computed,ref,watch,onMounted,onUnmounted} from 'vue'
import HomepageBlocks from '../Components/HomepageBlocks.vue'
import type {HomeBlock} from '../Components/homepage'
defineOptions({layout:PublicLayout})
type Artist={id:number,name:string,slug:string,genre:string|null,bio:string|null,artwork_id:number|null}
const props=defineProps<{site:{name?:string,logo?:string},artists:Artist[],featuredVideo:{id:number,title:string,youtube_id:string}|null,slides:{key:string,name:string,kicker:string,description:string,artwork_id:number|null,url:string|null,cta:string|null,image_url?:string|null,mobile_image_url?:string|null}[],rotationSeconds:number,autoRotate:boolean,homeBlocks:HomeBlock[],releases:{id:number,title:string,slug:string,kind:string,artwork_id:number|null,artist_name:string,artist_slug:string}[]}>()
const index=ref(0)
const slides=computed(()=>props.slides)
const current=computed(()=>slides.value[index.value]||null)
watch(slides,()=>{if(index.value>=slides.value.length)index.value=0})
const paused=ref(false),hover=ref(false),focused=ref(false),hidden=ref(false),reduced=ref(false),offset=ref(0)
let timer:number|undefined,media:MediaQueryList|undefined,touchX=0
function clearTimer(){if(timer!==undefined)window.clearInterval(timer);timer=undefined}
function next(delta:number){if(slides.value.length)index.value=(index.value+delta+slides.value.length)%slides.value.length}
function restart(){clearTimer();if(props.autoRotate&&!paused.value&&!hover.value&&!focused.value&&!hidden.value&&!reduced.value&&slides.value.length>1)timer=window.setInterval(()=>next(1),Math.max(3,Math.min(30,props.rotationSeconds||6))*1000)}
function motion(){reduced.value=!!media?.matches;if(reduced.value)offset.value=0;restart()}
function visibility(){hidden.value=document.hidden;restart()}
function scroll(){if(!reduced.value)offset.value=Math.min(50,Math.max(0,window.scrollY*.12))}
function focusOut(e:FocusEvent){focused.value=e.relatedTarget instanceof Node&&(e.currentTarget as HTMLElement).contains(e.relatedTarget)}
function startTouch(e:TouchEvent){touchX=e.changedTouches[0]?.clientX??0}
function endTouch(e:TouchEvent){const delta=(e.changedTouches[0]?.clientX??touchX)-touchX;if(Math.abs(delta)>55)next(delta<0?1:-1)}
watch([paused,hover,focused,hidden,()=>props.autoRotate,()=>props.rotationSeconds,()=>slides.value.length,index],restart)
onMounted(()=>{media=window.matchMedia('(prefers-reduced-motion: reduce)');media.addEventListener('change',motion);document.addEventListener('visibilitychange',visibility);window.addEventListener('scroll',scroll,{passive:true});motion();visibility();scroll()})
onUnmounted(()=>{clearTimer();media?.removeEventListener('change',motion);document.removeEventListener('visibilitychange',visibility);window.removeEventListener('scroll',scroll)})
const image=computed(()=>current.value?.image_url||(current.value?.artwork_id?'/artwork/'+current.value.artwork_id:null))
</script>
<template>
<main>
<section class="pm-hero pm-culture-hero" aria-label="Homepage campaigns" @mouseenter="hover=true" @mouseleave="hover=false" @focusin="focused=true" @focusout="focusOut" @touchstart.passive="startTouch" @touchend.passive="endTouch">
<Transition name="pm-campaign"><picture v-if="image" :key="current?.key" class="pm-hero-picture" :style="{transform:'translateY('+offset+'px)'}"><source v-if="current?.mobile_image_url" media="(max-width: 700px)" :srcset="current.mobile_image_url"><img :src="image" alt="" fetchpriority="high"></picture></Transition><div class="pm-hero-wash" aria-hidden="true"></div><div class="pm-vinyl" aria-hidden="true"></div>
<div class="pm-hero-content"><p class="pm-kicker">{{site.name||'Polyversal Music'}} presents</p><p v-if="current" class="pm-hero-artist">{{current.kicker}}</p><h1>{{current?.name||'Music. Culture. Connection.'}}</h1><p>{{current?current.description:'Discover the artists and music behind our independent label.'}}</p><Link v-if="current?.url" :href="current.url" class="pm-gold-button">{{current.cta}} →</Link><Link v-else-if="!current" href="/artists" class="pm-gold-button">Explore our roster →</Link></div>
<template v-if="slides.length>1"><button class="pm-arrow prev" aria-label="Previous campaign" @click="next(-1)">‹</button><button class="pm-arrow next" aria-label="Next campaign" @click="next(1)">›</button><div class="pm-dots"><button v-for="(a,i) in slides" :key="a.key" :aria-label="'Show '+a.name" :aria-pressed="i===index" :class="{active:i===index}" @click="index=i"></button><button v-if="autoRotate" class="pm-rotation" :aria-label="paused?'Resume automatic rotation':'Pause automatic rotation'" @click="paused=!paused">{{paused?'▶':'Ⅱ'}}</button></div></template>
</section>
<div class="pm-body"><HomepageBlocks :blocks="homeBlocks||[]" placement="hero"/>
<div class="pm-home-lead"><section id="music"><div class="pm-section-head"><h2>Featured releases</h2></div><div v-if="releases.length" class="pm-roster-grid"><ReleaseCard v-for="r in releases" :key="r.id" :release="r"/></div><div v-else class="pm-empty">New music is on the way.</div><Link href="/music" class="text-gold inline-block mt-3">View all music →</Link></section>
<section class="pm-home-roster"><div class="pm-section-head"><h2>Our roster</h2><Link href="/artists" aria-label="View all artists">→</Link></div><p class="pm-sub">Meet the artists behind the sound.</p><div v-if="artists.length" class="pm-roster-mini"><ArtistCard v-for="a in artists.slice(0,4)" :key="a.id" :artist="a"/></div><div v-else class="pm-empty">Our roster is coming soon.</div></section>
</div><HomepageBlocks :blocks="homeBlocks||[]" placement="releases"/><div class="pm-discover pm-home-discover"><section id="videos"><div class="pm-section-head"><h2>Featured video</h2></div><p class="pm-sub">Experience the vision.</p><YouTubeVideo v-if="featuredVideo" :video="featuredVideo"/><div v-else class="pm-empty pm-feature">Video premieres coming soon.</div><Link href="/videos" class="text-gold inline-block mt-2">All videos →</Link></section>
<section id="store"><div class="pm-section-head"><h2>Exclusive merch drops</h2></div><p class="pm-sub">Label-first collections. Limited runs.</p><div class="pm-empty pm-feature pm-vault"><span>THE VAULT<br> COLLECTION</span><Link href="/store" class="text-gold">Shop merchandise →</Link></div></section></div>
<HomepageBlocks :blocks="homeBlocks||[]" placement="discovery"/></div>
<section class="pm-pass" id="stream-pass"><div><p class="pm-kicker">Stream Pass</p><h2>Go deeper with Polyversal.</h2></div><p>Full-length streaming · Download discounts · Exclusive catalog access</p><Link href="/commerce" class="pm-outline">Stream Pass · $9.99/month</Link></section>
<div v-if="homeBlocks?.some(b=>b.placement==='pass'&&b.enabled)" class="pm-body"><HomepageBlocks :blocks="homeBlocks" placement="pass"/></div></main>
</template>
