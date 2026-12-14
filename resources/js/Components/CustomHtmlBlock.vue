<script setup lang="ts">
import {computed} from 'vue'
import DOMPurify from 'dompurify'
const props=withDefaults(defineProps<{html:string,height?:number,light?:boolean}>(),{height:320})
const height=computed(()=>Math.max(120,Math.min(1600,Number.isFinite(props.height)?props.height:320)))
// Render only inside an opaque-origin, script-disabled iframe. Never use v-html on the host.
const documentSource=computed(()=>{
  const markup=DOMPurify.sanitize(props.html,{
    ALLOWED_TAGS:['div','section','article','header','footer','main','aside','h1','h2','h3','h4','h5','h6','p','span','strong','b','em','i','u','s','small','mark','br','hr','ul','ol','li','dl','dt','dd','blockquote','pre','code','table','thead','tbody','tfoot','tr','th','td','caption','figure','figcaption','img','style','details','summary'],
    ALLOWED_ATTR:['class','id','style','title','alt','src','width','height','colspan','rowspan','scope','open','role','dir','lang'],
    ALLOW_DATA_ATTR:false,ALLOW_ARIA_ATTR:true,FORCE_BODY:true,
    FORBID_TAGS:['script','iframe','object','embed','form','input','button','textarea','select','meta','base','link','svg','math','template'],
  })
  const theme=props.light?'html{color-scheme:light}body{color:#141414;background:#f5f1e9}':''
  return '<!doctype html><html lang="en"><head><meta charset="utf-8"><meta http-equiv="Content-Security-Policy" content="default-src \'none\'; style-src \'unsafe-inline\'; img-src data:; font-src data:; base-uri \'none\'; form-action \'none\'; object-src \'none\'"><meta name="viewport" content="width=device-width, initial-scale=1"><style>*,*::before,*::after{box-sizing:border-box}html{color-scheme:dark}body{margin:0;padding:12px;color:#f5e8d9;background:transparent;font:15px/1.6 Arial,sans-serif;overflow-wrap:anywhere}img{max-width:100%;height:auto}table{max-width:100%;border-collapse:collapse}'+theme+'</style></head><body>'+markup+'</body></html>'
})
</script>
<template><iframe title="Custom HTML block" sandbox="" referrerpolicy="no-referrer" :srcdoc="documentSource" :style="{height:height+'px'}" class="pv-custom-html"></iframe></template>
