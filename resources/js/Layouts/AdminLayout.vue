<script setup lang="ts">
import { computed, ref, watch, onMounted, onBeforeUnmount } from 'vue'
import { Link, router, usePage } from '@inertiajs/vue3'
import ControlIcon from '../Components/ControlIcon.vue'
type Auth={name?:string,role?:string,roles?:string[],email_verified_at?:string|null}
type Brand={name?:string,logo?:string}
type Nav={label:string,href:string,icon?:string}
const page=usePage()
const auth=computed(()=>page.props.auth as Auth|null)
const brand=computed(()=>(page.props.controlBrand||{}) as Brand)
const pathname=computed(()=>page.url.split('?')[0]||'/')
const view=computed(()=>new URLSearchParams(page.url.split('?')[1]||'').get('view'))
const limited=computed(()=>['Security','VerifyEmail','Onboarding'].includes(page.component)||pathname.value.startsWith('/onboarding/'))
const artistOnly=computed(()=>pathname.value==='/artist'||pathname.value.startsWith('/artist/'))
const roles=computed(()=>auth.value?.roles||[])
const owner=computed(()=>auth.value?.role==='owner'&&!artistOnly.value)
const manager=computed(()=>!artistOnly.value&&roles.value.some(r=>['owner','administrator'].includes(r)))
const artistAccess=computed(()=>roles.value.some(r=>['owner','artist','producer'].includes(r)))
const staff=computed(()=>roles.value.some(r=>['owner','administrator','moderator'].includes(r)))
const legal=computed(()=>!!page.props.labelAlpha&&!!auth.value?.email_verified_at&&(owner.value||artistOnly.value&&artistAccess.value))
const base=computed(()=>artistOnly.value?'/artist':'/admin')
const groups=computed(()=>{
 const b=base.value
 const group=(title:string,items:Nav[])=>({title,items})
 const catalog:Nav[]=(artistOnly.value?artistAccess.value:manager.value)?[
  {label:artistOnly.value?'Artist profile':'Artists',href:b+'/catalog?view=artists',icon:'Artists'},
  ...(!artistOnly.value&&legal.value?[{label:'Artist signing',href:'/admin/legal'}]:[]),
  {label:'Releases & tracks',href:b+'/catalog?view=releases'},
  {label:'Videos',href:b+'/catalog/videos'},
  {label:'Media library',href:b+'/catalog?view=media'},
  ...(legal.value?[{label:'Legal Docs',href:artistOnly.value?'/onboarding':'/admin/legal'}]:[])
 ]:[]
 return [
  group('Workspace',[{label:'Overview',href:b},...(legal.value?[{label:'Analytics & insights',href:b+'/analytics'}]:[])]),
  group('Catalog & artists',catalog),
  group('Website',manager.value?[{label:'Homepage & sliders',href:'/admin/website?view=slides'},{label:'Featured content',href:'/admin/website?view=featured'},{label:'Custom pages',href:'/admin/website?view=pages'},{label:'Navigation',href:'/admin/website?view=navigation'}]:[]),
  group('Commerce & finance',[
   ...((artistOnly.value?artistAccess.value:manager.value)?[{label:'Merchandise',href:b+'/catalog/merch'}]:[]),
   ...(manager.value?[{label:'Orders & inventory',href:'/admin/orders'}]:[]),
   ...(owner.value&&legal.value?[{label:'Stream Pass & wallets',href:'/admin/royalties'}]:[]),
   ...(legal.value?[{label:'Royalties & payouts',href:b+'/royalties'}]:[])
  ]),
  group('Administration',owner.value?[{label:'Users & permissions',href:'/admin/users'},{label:'System & audit logs',href:'/admin/audit'}]:[])
 ].filter(g=>g.items.length)
})
const systemLinks=computed<Nav[]>(()=>[
 ...(manager.value?[{label:'Settings',href:'/admin/settings'},{label:'Software updates',href:'/admin/updates'}]:[]),
 ...(owner.value?[{label:'Stripe payments',href:'/admin/settings/payments'},{label:'SMTP email',href:'/admin/settings/email'},{label:'Payment recovery',href:'/admin/payments/recovery'},{label:'Membership invoices',href:'/admin/payments/invoices'},{label:'Stripe report',href:'/admin/payments/report'}]:[])
])
const navItems=computed(()=>[...groups.value.flatMap(g=>g.items),...systemLinks.value])
const mobile=ref(false),collapsed=ref(false),query=ref(''),aiOpen=ref(false),quick=ref(false)
const menuButton=ref<HTMLButtonElement|null>(null)
const aiButton=ref<HTMLButtonElement|null>(null)
const matches=computed(()=>query.value.trim()?navItems.value.filter(n=>n.label.toLowerCase().includes(query.value.trim().toLowerCase())).slice(0,8):[])
function active(href:string){
 const [p,q]=href.split('?')
 if(q)return pathname.value===p&&(view.value|| (p.endsWith('/website')?'slides':'artists'))===new URLSearchParams(q).get('view') || (q==='view=releases'&&pathname.value.startsWith(p+'/releases/'))
 return pathname.value===p||(p.endsWith('/legal')&&pathname.value.startsWith(p+'/'))
}
const title=computed(()=>navItems.value.find(n=>active(n.href))?.label||({Tracks:'Track manager',LegalCase:'Legal case',StripeDispute:'Stripe dispute',Security:'Secure access',VerifyEmail:'Verify email',Onboarding:'Artist onboarding'} as Record<string,string>)[page.component]||'Workspace')
function go(href:string){mobile.value=false;query.value='';quick.value=false;router.visit(href)}
function closeMobile(){mobile.value=false;menuButton.value?.focus()}
function closeAI(){aiOpen.value=false;aiButton.value?.focus()}
function escape(e:KeyboardEvent){if(e.key==='Escape'){if(aiOpen.value)closeAI();else if(mobile.value)closeMobile();else {query.value='';quick.value=false}}}
watch(()=>page.url,()=>{mobile.value=false;query.value='';quick.value=false})
onMounted(()=>document.addEventListener('keydown',escape))
onBeforeUnmount(()=>document.removeEventListener('keydown',escape))
</script>
<template>
<div v-if="limited" class="pv-access pv-admin">
 <header class="pv-access-header"><img v-if="brand.logo" src="/branding/logo" alt="Official label logo"><strong v-else>{{brand.name||'Polyversal Music'}}</strong><span>Secure workspace</span></header>
 <slot/>
</div>
<div v-else class="pv-shell pv-admin" :class="{'pv-collapsed':collapsed}">
 <button v-if="mobile" class="pv-nav-scrim" aria-label="Close navigation" @click="closeMobile"></button>
 <aside id="pv-admin-navigation" class="pv-sidebar" :class="{'pv-open':mobile}"><button v-if="mobile" type="button" class="pv-close-sidebar" aria-label="Close workspace menu" @click="closeMobile">✕</button>
  <div class="pv-side-brand"><img v-if="brand.logo" src="/branding/logo" alt="Official label logo"><b v-else>{{brand.name||'Polyversal Music'}}</b><small>{{artistOnly?'ARTIST PORTAL':'LABEL CONTROL'}}</small></div>
  <div class="pv-workspace"><span class="pv-avatar">{{(brand.name||'P')[0]}}</span><div><strong>{{brand.name||'Polyversal Music'}}</strong><small>{{artistOnly?'Artist workspace':'Label workspace'}}</small></div></div>
  <nav class="pv-menu" aria-label="Workspace navigation">
   <section v-for="group in groups" :key="group.title"><h3>{{group.title}}</h3><button v-for="item in group.items" :key="item.label" type="button" :class="{'pv-active':active(item.href)}" :aria-current="active(item.href)?'page':undefined" :title="item.label" @click="go(item.href)"><ControlIcon class="pv-nav-icon" :name="item.icon||item.label"/><span>{{item.label}}</span></button></section>
  </nav>
  <div class="pv-side-foot">
   <Link v-for="item in systemLinks" :key="item.href" :href="item.href" :class="{'pv-active':active(item.href)}" :title="item.label">{{item.label}}</Link>
   <Link v-if="!auth?.email_verified_at" href="/verify-email">Verify email</Link>
   <Link v-if="!artistOnly&&artistAccess" href="/artist">Artist workspace</Link>
   <Link v-if="artistOnly&&staff" href="/admin">Label Control</Link>
   <Link href="/">Public website ↗</Link>
   <Link href="/logout" method="post" as="button">Sign out</Link>
   <small>POLYVERSAL CMS</small>
  </div>
 </aside>
 <div class="pv-main">
  <header class="pv-toolbar">
   <button ref="menuButton" type="button" class="pv-mobile-toggle" aria-label="Toggle workspace navigation" aria-controls="pv-admin-navigation" :aria-expanded="mobile" @click="mobile=!mobile">☰</button>
   <button type="button" class="pv-desktop-toggle" :aria-label="collapsed?'Expand sidebar':'Collapse sidebar'" :aria-expanded="!collapsed" @click="collapsed=!collapsed">☰</button>
   <div class="pv-breadcrumb"><small>{{artistOnly?'Artist Portal':'Label Control'}}</small><strong>{{title}}</strong></div>
   <div class="pv-header-search"><label class="sr-only" for="pv-nav-search">Find a workspace page</label><input id="pv-nav-search" v-model="query" placeholder="Find a page…" autocomplete="off"><div v-if="query.trim()" class="pv-search-results"><button v-for="item in matches" :key="item.label" type="button" @click="go(item.href)">{{item.label}} ↗</button><p v-if="!matches.length">No matching pages.</p></div></div>
   <div v-if="manager||artistOnly&&artistAccess" class="pv-quick"><button type="button" class="pv-secondary" :aria-expanded="quick" @click="quick=!quick">Quick actions</button><div v-if="quick" class="pv-search-results"><button type="button" @click="go(base+'/catalog?view=artists')">Manage artists</button><button type="button" @click="go(base+'/catalog?view=releases')">Import album ZIP</button><button type="button" @click="go(base+'/catalog?view=media')">Upload artwork</button><button v-if="manager" type="button" @click="go('/admin/website?view=slides')">Manage campaigns</button></div></div>
   <div class="pv-header-account"><span class="pv-avatar">{{auth?.name?.slice(0,2).toUpperCase()||'PM'}}</span><div><strong>{{auth?.name||'Workspace'}}</strong><small>{{auth?.role||''}}</small></div></div>
  </header>
  <div class="pv-admin-content"><slot/></div>
 </div>
 <template v-if="manager">
  <button ref="aiButton" type="button" class="pv-ai-launch" aria-label="Polyversal AI" :aria-expanded="aiOpen" aria-controls="pv-ai-drawer" @click="aiOpen=!aiOpen">✦ Polyversal AI</button>
  <section v-if="aiOpen" id="pv-ai-drawer" class="pv-ai-drawer" aria-label="Polyversal AI">
   <div class="pv-pane-head"><div><h2>Polyversal AI</h2><small>Local label assistant</small></div><button type="button" aria-label="Close AI assistant" @click="closeAI">✕</button></div>
   <div class="p-5 grid gap-3"><span class="pv-status">Not connected</span><p>The local AI engine is not connected to this build. Normal CMS management remains available.</p><p class="text-sm text-white/60">The future local assistant will prepare authorized artist, release and campaign actions for review. No external AI API is required by this interface.</p></div>
  </section>
 </template>
</div>
</template>
