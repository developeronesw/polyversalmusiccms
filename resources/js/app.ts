import '../css/app.css'
import { createApp, h, type DefineComponent } from 'vue'
import { createInertiaApp } from '@inertiajs/vue3'
import AdminLayout from './Layouts/AdminLayout.vue'
import '../css/admin.css'
import '../css/studio.css'
const controlPages = new Set(['Dashboard','Catalog','Tracks','VideoStudio','MerchStudio','Orders','WebsiteStudio','Analytics','Royalties','LegalStudio','LegalCase','Onboarding','Users','AuditLog','Settings','PaymentSettings','EmailSettings','PaymentRecovery','MembershipInvoices','StripeDispute','StripeReport','Updates','Security','VerifyEmail'])
const pages = import.meta.glob<{default: DefineComponent}>('./Pages/*.vue')
createInertiaApp({
  resolve: async (name) => {
    const page = pages['./Pages/'+name+'.vue']
    if (!page) throw new Error('Unknown page')
    const component = (await page()).default as DefineComponent & { layout?: typeof AdminLayout }
    if (controlPages.has(name)) component.layout = AdminLayout
    return component
  },
  setup({el,App,props,plugin}) { createApp({render:()=>h(App,props)}).use(plugin).mount(el) },
})
