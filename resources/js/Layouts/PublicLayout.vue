<script setup lang="ts">
import {computed,onMounted,onUnmounted,ref,watch} from 'vue'
import PersistentPlayer from '../Components/PersistentPlayer.vue'
import {player} from '../audio/player'
import {Link,usePage} from '@inertiajs/vue3'
const page=usePage()
const site=computed(()=>page.props.site as {name?:string,logo?:string}|undefined)
const solid=ref(false),menu=ref(false)
const nav=computed(()=>(page.props.websiteNavigation||[]) as {label:string,url:string,side:string}[])
const accountHref=computed(()=>{const auth=page.props.auth as {roles?:string[]}|null;return auth?.roles?.some(r=>['owner','administrator','moderator','artist','producer'].includes(r))?'/security':auth?'/account':'/login'})
watch(()=>((page.props.auth as {id?:number}|null)?.id??null),(id,previous)=>{if(id!==previous)player.clear()})
function scroll(){solid.value=window.scrollY>20}
onMounted(()=>{scroll();window.addEventListener('scroll',scroll,{passive:true})})
onUnmounted(()=>{window.removeEventListener('scroll',scroll);player.clear()})
</script>
<template><div class="pm-public" :class="{'pm-has-player':player.state.current,'pm-idle-player-space':!player.state.current}">
<header class="pm-header" :class="{solid}">
<nav class="pm-left"><Link v-for="item in nav.filter(n=>n.side==='left')" :key="item.url" :href="item.url" :class="{current:page.url===item.url}">{{item.label}}</Link></nav>
<button class="pm-mobile-menu" aria-label="Toggle navigation" :aria-expanded="menu" @click="menu=!menu">☰</button>
<Link href="/" class="pm-logo" :aria-label="site?.name||'Polyversal Music'"><img v-if="site?.logo" src="/branding/logo" alt="Label logo"><span v-else>{{site?.name||'Polyversal Music'}}</span></Link>
<nav class="pm-right"><Link v-for="item in nav.filter(n=>n.side==='right')" :key="item.label" :href="item.url">{{item.label}}</Link><Link :href="accountHref" aria-label="Account"><svg viewBox="0 0 24 24" width="19" height="19" fill="none" stroke="currentColor" stroke-width="1.4"><circle cx="12" cy="7" r="4"/><path d="M4 22v-3a8 8 0 0 1 16 0v3"/></svg></Link></nav>
<nav v-if="menu" class="pm-mobile-nav"><Link v-for="item in nav" :key="item.label" :href="item.url" @click="menu=false">{{item.label}}</Link><Link :href="accountHref" @click="menu=false">Account</Link></nav>
</header>
<slot/>
<footer id="about" class="pm-footer"><div><Link href="/" class="pm-footer-logo"><img v-if="site?.logo" src="/branding/logo" alt="Label logo"><span v-else>{{site?.name||'Polyversal Music'}}</span></Link><p>Music. Culture. Connection.</p></div><nav><Link href="/artists">Our artists</Link><Link :href="accountHref">Label access</Link></nav><small>© {{new Date().getFullYear()}} {{site?.name||'Polyversal Music'}}</small></footer>
<PersistentPlayer/>
</div></template>
