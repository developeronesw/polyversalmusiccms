import '../css/app.css'
import { createApp, h, type DefineComponent } from 'vue'
import { createInertiaApp } from '@inertiajs/vue3'
const pages = import.meta.glob<{default: DefineComponent}>('./Pages/*.vue')
createInertiaApp({
  resolve: async (name) => {
    const page = pages['./Pages/'+name+'.vue']
    if (!page) throw new Error('Unknown page')
    return (await page()).default
  },
  setup({el,App,props,plugin}) { createApp({render:()=>h(App,props)}).use(plugin).mount(el) },
})
