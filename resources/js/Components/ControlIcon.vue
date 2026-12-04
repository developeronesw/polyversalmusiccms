<script setup lang="ts">
import {computed} from 'vue'
const props=defineProps<{name:string}>()
const paths:Record<string,string> = {
 'Overview':'M3 3h7v7H3z M14 3h7v7h-7z M3 14h7v7H3z M14 14h7v7h-7z',
 'Analytics & insights':'M3 3v18h18 M6 15l5-5 4 3 6-7',
 'Artists':'M16 21v-2a4 4 0 0 0-4-4H6a4 4 0 0 0-4 4v2 M9 11a4 4 0 1 0 0-8 4 4 0 0 0 0 8 M22 21v-2a4 4 0 0 0-3-4 M16 3a4 4 0 0 1 0 8',
 'Artist signing':'M5 3h14v18H5z M8 13l3 3 5-6',
 'Releases & tracks':'M12 22a10 10 0 1 0 0-20 10 10 0 0 0 0 20 M12 15a3 3 0 1 0 0-6 3 3 0 0 0 0 6',
 'Videos':'M3 5h18v14H3z M10 9l5 3-5 3z',
 'Media library':'M3 4h18v16H3z M3 16l5-5 4 4 4-5 5 6 M8 8h.01',
 'Legal Docs':'M5 10h14v11H5z M8 10V7a4 4 0 0 1 8 0v3',
 'Homepage & sliders':'M3 4h18v16H3z M3 9h18 M7 13h4',
 'Featured content':'M12 2l3 6 7 1-5 5 1 7-6-3-6 3 1-7-5-5 7-1z',
 'Custom pages':'M5 3h9l5 5v13H5z M14 3v5h5 M8 13h8 M8 16h8',
 'Navigation':'M4 6h16 M4 12h16 M4 18h16',
 'Merchandise':'M4 8h16l1 13H3z M8 8V5a4 4 0 0 1 8 0v3',
 'Orders & inventory':'M3 3h7v7H3z M14 3h7v7h-7z M3 14h7v7H3z M14 14h7v7h-7z',
 'Stream Pass & wallets':'M3 5h18v14H3z M16 10h5v5h-5z',
 'Royalties & payouts':'M12 2v20 M17 6H9a4 4 0 0 0 0 8h6a4 4 0 0 1 0 8H6',
 'Users & permissions':'M3 3h7v7H3z M14 3h7v7h-7z M3 14h7v7H3z M14 14h7v7h-7z',
 'System & audit logs':'M5 3h14v18H5z M8 7h8 M8 11h8 M8 15h8',
}
const path=computed(()=>paths[props.name]||paths['Overview'])
</script>
<template><svg viewBox="0 0 24 24" width="16" height="16" fill="none" stroke="currentColor" stroke-width="1.5" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path :d="path"/></svg></template>
