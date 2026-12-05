<script setup lang="ts">
import { computed, ref } from 'vue'
import ControlIcon from '../Components/ControlIcon.vue'
import { Link, usePage, router } from '@inertiajs/vue3'
const props=defineProps<{site:{name?:string,logo?:string,login_art?:string},artistOnly:boolean}>()
const page=usePage()
const auth=computed(()=>page.props.auth as {name?:string,role?:string,roles?:string[],email_verified_at?:string|null}|null)
const canManage=computed(()=>!props.artistOnly&&(auth.value?.roles||[]).some(r=>['owner','administrator'].includes(r)))
const mobile=ref(false)
const groups=computed(()=>props.artistOnly?[
{title:'Workspace',items:['Overview','Analytics & insights']},{title:'Catalog',items:['Artist profile','Releases & tracks','Videos','Media library','Legal Docs']},{title:'Commerce & finance',items:['Merchandise','Royalties & payouts']}
]:[{title:'Workspace',items:['Overview','Analytics & insights']},{title:'Catalog & artists',items:['Artists','Artist signing','Releases & tracks','Videos','Media library','Legal Docs']},{title:'Website',items:['Homepage & sliders','Featured content','Custom pages','Navigation']},{title:'Commerce & finance',items:['Merchandise','Orders & inventory','Stream Pass & wallets','Royalties & payouts']},{title:'Administration',items:['Users & permissions','System & audit logs']}])
const tabs=['Overview','Audience','Catalog','Financials','Website']
const selected=ref('Overview')
const period=ref('30D')
const section=ref('')
function open(name:string){if(name==='Videos'&&(props.artistOnly||canManage.value)){router.visit((props.artistOnly?'/artist':'/admin')+'/catalog/videos');return}const website:Record<string,string>={'Homepage & sliders':'slides','Featured content':'featured','Custom pages':'pages','Navigation':'navigation'};if(website[name]&&canManage.value){router.visit('/admin/website?view='+website[name]);return}const views:Record<string,string>={'Artists':'artists','Artist profile':'artists','Releases & tracks':'releases','Media library':'media'};if(views[name]&&(props.artistOnly||canManage.value)){router.visit((props.artistOnly?'/artist':'/admin')+'/catalog?view='+views[name]);return}if(name==='Users & permissions'&&auth.value?.role==='owner'&&!props.artistOnly){router.visit('/admin/users');return}section.value=name;mobile.value=false}
</script>
<template>
<div class="pv-shell">
<aside class="pv-sidebar" :class="{'pv-open':mobile}">
<div class="pv-side-brand"><img v-if="site.logo" src="/branding/logo" alt="Official label logo"><b v-else>{{site.name||'Polyversal Music'}}</b><small>{{artistOnly?'ARTIST PORTAL':'LABEL CONTROL'}}</small></div>
<div class="pv-workspace"><span class="pv-avatar">{{(site.name||'P')[0]}}</span><div><strong>{{site.name||'Polyversal Music'}}</strong><small>{{artistOnly?'Artist workspace':'Label workspace'}}</small></div></div>
<nav class="pv-menu"><section v-for="group in groups" :key="group.title"><h3>{{group.title}}</h3><button v-for="item in group.items" :key="item" @click="item==='Overview'?(section='',mobile=false):open(item)" :class="{'pv-active':item==='Overview'&&!section||section===item}"><ControlIcon class="pv-nav-icon" :name="item"/>{{item}}</button></section></nav>
<div class="pv-side-foot"><Link v-if="auth?.role==='owner'&&!artistOnly" href="/admin/users">◇ &nbsp; Manage user roles</Link><Link v-if="!auth?.email_verified_at" href="/verify-email">◇ &nbsp; Verify email</Link><Link v-if="!artistOnly&&(auth?.roles||[]).some(r=>['owner','artist','producer'].includes(r))" href="/artist">♪ &nbsp; Artist workspace</Link><Link v-if="artistOnly&&(auth?.roles||[]).some(r=>['owner','administrator','moderator'].includes(r))" href="/admin">↗ &nbsp; Label Control</Link><Link v-if="canManage" href="/admin/settings">⚙ &nbsp; Settings</Link><Link v-if="canManage" href="/admin/updates">↻ &nbsp; Software updates</Link><Link href="/">↗ &nbsp; Public website</Link><Link href="/logout" method="post" as="button">↪ &nbsp; Sign out</Link><small>POLYVERSAL CMS · 0.1.0-alpha</small></div>
</aside>
<main class="pv-main">
<header class="pv-toolbar"><button class="pv-mobile-toggle" @click="mobile=!mobile" :aria-expanded="mobile">☰</button><span>{{artistOnly?'Artist Portal':'Label Control'}} &nbsp; / &nbsp; <strong>{{section||'Overview'}}</strong></span><div class="flex items-center gap-3"><span class="pv-avatar">{{auth?.name?.slice(0,2).toUpperCase()||'PM'}}</span><div class="hidden sm:block"><strong>{{auth?.name||'Workspace'}}</strong><small>{{auth?.role||''}}</small></div></div></header>
<div class="pv-content">
<nav class="pv-tabs"><button v-for="tab in tabs.filter(t=>!artistOnly||t!=='Website')" :key="tab" :class="{active:selected===tab&&!section}" @click="selected=tab;section=tab==='Overview'?'':tab">{{tab}}</button><small>● &nbsp; FOUNDATION</small></nav>
<div v-if="section" class="pv-pane mt-5"><div class="pv-pane-head"><h2>{{section}}</h2><button @click="section='';selected='Overview'">← Overview</button></div><p class="p-5 text-[#b7aab4]">This workspace is reserved for its connected module. No sample statistics or simulated actions are presented as live data.</p></div>
<template v-else>
<div class="pv-title-row"><div><p class="pv-eyebrow">Workspace / Release &amp; Campaign Studio</p><h1>Release &amp; Campaign Studio</h1><p class="text-[#aa9ca7] text-sm mt-1">{{artistOnly?'Manage your music and artist activity':'Manage what fans discover on Polyversal'}}</p></div><div class="pv-period"><button v-for="p in ['7D','30D','90D']" :key="p" :class="{active:period===p}" @click="period=p">{{p}}</button></div></div>
<div class="pv-studio-grid">
<div class="grid gap-3 content-start">
<section class="pv-pane"><div class="pv-pane-head"><h2>{{artistOnly?'Your release spotlight':'Homepage broadcast'}}</h2><button v-if="!artistOnly" @click="open('Homepage & sliders')">Manage slides ↗</button></div><div class="pv-broadcast" :style="!artistOnly&&site.login_art?{backgroundImage:'linear-gradient(90deg,#170c16dd,#170c1620),url(/branding/login-art)'}:{}"><p class="pv-eyebrow">● &nbsp; Promotional slot</p><h2>No campaign published</h2><p>Ready for your first release.</p><button class="btn mt-4" @click="open(artistOnly?'Releases & tracks':'Homepage & sliders')">{{artistOnly?'Release workspace':'Campaign workspace'}}</button></div></section>
<section class="pv-pane"><div class="pv-pane-head"><h2>Promotional sequence</h2><span class="text-xs text-gold">Catalog integration pending</span></div><div class="pv-table-header"><span>Campaign / release</span><span>Placement</span><span>State</span></div><p class="p-6 text-sm text-[#aa9ca7]">No campaigns yet. Published campaigns will appear here.</p></section>
<section class="pv-pane"><div class="pv-pane-head"><h2>Publishing tools</h2></div><div class="pv-toolgrid"><button v-for="item in (artistOnly?['Releases & tracks','Media library']:['Custom pages','Navigation','Featured content','Media library'])" :key="item" @click="open(item)"><ControlIcon :name="item"/><span>{{item}}</span><span>↗</span></button></div></section>
</div>
<div class="grid gap-3 content-start">
<section class="pv-pane"><div class="pv-pane-head"><h2>Catalog pulse</h2></div><div class="grid grid-cols-2"><div v-for="m in ['Qualified streams','Unique listeners']" :key="m" class="p-3 border-r border-white/10"><small class="text-[#aa9ca7]">{{m}}</small><p class="text-3xl font-semibold my-1">—</p><small class="text-[#aa9ca7]">Not connected · {{period}}</small></div></div><div class="pv-table-header"><span>Artist / release</span><span>Streams</span><span>Share</span></div><p class="p-5 text-sm text-[#aa9ca7]">Analytics will populate from verified playback events.</p></section>
<section class="pv-pane"><div class="pv-pane-head"><h2>{{artistOnly?'Artist controls':'Featured artist & release controls'}}</h2></div><div class="p-4 text-sm text-[#aa9ca7]">Manage content without changing the approved design.<button v-for="item in (artistOnly?['Releases & tracks','Media library']:['Featured content','Custom pages','Navigation','Media library'])" :key="item" class="pv-control-link" @click="open(item)"><span><ControlIcon :name="item"/> {{item}}</span><span>↗</span></button></div></section>
<section class="pv-pane"><div class="pv-pane-head"><h2>Workspace activity</h2></div><p class="p-4 text-sm text-[#aa9ca7]">Application initialized. Activity feed integration pending.</p></section>
</div></div></template>
</div></main></div>
</template>
