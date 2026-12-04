<script setup lang="ts">
import {computed,onMounted,onUnmounted,ref} from 'vue'
import PersistentPlayer from '../Components/PersistentPlayer.vue'
import {player} from '../audio/player'
import {Link,usePage} from '@inertiajs/vue3'
const page=usePage()
const site=computed(()=>page.props.site as {name?:string,logo?:string}|undefined)
const solid=ref(false),menu=ref(false)
const accountHref=computed(()=>{const auth=page.props.auth as {roles?:string[]}|null;return auth?.roles?.some(r=>['owner','administrator','moderator','artist','producer'].includes(r))?'/security':auth?'/verify-email':'/login'})
function scroll(){solid.value=window.scrollY>20}
onMounted(()=>{scroll();window.addEventListener('scroll',scroll,{passive:true})})
onUnmounted(()=>{window.removeEventListener('scroll',scroll);player.clear()})
</script>
<template><div class="pm-public" :class="{'pm-has-player':player.state.current}">
<header class="pm-header" :class="{solid}">
<nav class="pm-left"><Link href="/" :class="{current:page.url==='/'}">Home</Link><Link href="/music">Music</Link><Link href="/artists" :class="{current:page.url.startsWith('/artists')}">Artists</Link><Link href="/#videos">Videos</Link><Link href="/#stream-pass">Stream Pass</Link></nav>
<button class="pm-mobile-menu" aria-label="Toggle navigation" :aria-expanded="menu" @click="menu=!menu">☰</button>
<Link href="/" class="pm-logo" :aria-label="site?.name||'Polyversal Music'"><img v-if="site?.logo" src="/branding/logo" alt="Label logo"><span v-else>{{site?.name||'Polyversal Music'}}</span></Link>
<nav class="pm-right"><Link href="/#store">Store</Link><Link href="/#store">The Vault</Link><Link href="/#about">About</Link><Link :href="accountHref" aria-label="Account"><svg viewBox="0 0 24 24" width="19" height="19" fill="none" stroke="currentColor" stroke-width="1.4"><circle cx="12" cy="7" r="4"/><path d="M4 22v-3a8 8 0 0 1 16 0v3"/></svg></Link></nav>
<nav v-if="menu" class="pm-mobile-nav"><Link v-for="item in [{name:'Home',url:'/'},{name:'Music',url:'/music'},{name:'Artists',url:'/artists'},{name:'Videos',url:'/#videos'},{name:'Stream Pass',url:'/#stream-pass'},{name:'Store',url:'/#store'},{name:'About',url:'/#about'},{name:'Sign in',url:'/login'}]" :key="item.name" :href="item.url" @click="menu=false">{{item.name}}</Link></nav>
</header>
<slot/>
<footer id="about" class="pm-footer"><div><Link href="/" class="pm-footer-logo"><img v-if="site?.logo" src="/branding/logo" alt="Label logo"><span v-else>{{site?.name||'Polyversal Music'}}</span></Link><p>Music. Culture. Connection.</p></div><nav><Link href="/artists">Our artists</Link><Link href="/login">Label access</Link></nav><small>© {{new Date().getFullYear()}} {{site?.name||'Polyversal Music'}}</small></footer>
<PersistentPlayer/>
</div></template>
