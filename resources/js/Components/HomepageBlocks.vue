<script setup lang="ts">
import CustomHtmlBlock from './CustomHtmlBlock.vue'
import type {HomeBlock} from './homepage'
defineProps<{blocks:HomeBlock[],placement:HomeBlock['placement']}>()
</script>
<template><section v-for="(b,i) in blocks.filter(b=>b.placement===placement&&b.enabled)" :key="i" class="pm-home-block"><CustomHtmlBlock v-if="b.type==='html'" :html="b.text" :height="b.height" light/><figure v-else-if="b.type==='image'&&b.image_id"><img :src="'/website-media/'+b.image_id" :alt="b.text" loading="lazy"></figure><h2 v-else-if="b.type==='heading'">{{b.text}}</h2><div v-else-if="b.type==='banner'" class="pm-editorial-banner">{{b.text}}</div><p v-else>{{b.text}}</p></section></template>
