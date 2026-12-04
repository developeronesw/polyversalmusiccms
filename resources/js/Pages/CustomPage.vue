<script setup lang="ts">
import PublicLayout from '../Layouts/PublicLayout.vue'
defineOptions({layout:PublicLayout})
defineProps<{contentPage:{title:string,blocks:{type:string,text:string}[]}}>()
</script>
<template><main class="pm-inner max-w-4xl mx-auto"><h1>{{contentPage.title}}</h1><section v-for="(block,i) in contentPage.blocks" :key="i" class="mt-6 whitespace-pre-wrap break-words"><h2 v-if="block.type==='heading'" class="text-2xl text-gold">{{block.text}}</h2><blockquote v-else-if="block.type==='quote'" class="border-l-2 border-gold pl-5 italic text-xl">{{block.text}}</blockquote><p v-else class="leading-relaxed">{{block.text}}</p></section></main></template>
