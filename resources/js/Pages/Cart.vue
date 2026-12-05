<script setup lang="ts">
import PublicLayout from '../Layouts/PublicLayout.vue'
import {Link,useForm,usePage} from '@inertiajs/vue3'
import {computed} from 'vue'
defineOptions({layout:PublicLayout})
const props=defineProps<{items:{id:number,size:string,stock:number,title:string,price_cents:number,shipping_cents:number,quantity:number}[],enabled:boolean,checkoutReady:boolean,verified:boolean}>()
const form=useForm({variant_id:0,quantity:0}),checkout=useForm({kind:'merch'}),page=usePage()
function change(id:number,qty:number){form.variant_id=id;form.quantity=qty;form.post('/cart',{preserveScroll:true})}
const subtotal=computed(()=>props.items.reduce((s,i)=>s+i.quantity*i.price_cents,0))
const shipping=computed(()=>props.items.reduce((s,i)=>s+i.quantity*i.shipping_cents,0))
const money=(n:number)=>'$'+(n/100).toFixed(2)
</script>
<template><main class="pm-inner"><h1>Shopping cart</h1><p>US shipping only · test checkout.</p><p v-if="!enabled" class="text-gold">Test commerce is disabled on this installation.</p><p v-if="page.props.flash">{{page.props.flash}}</p><p v-for="(e,k) in {...form.errors,...checkout.errors}" :key="k" class="text-red-300">{{e}}</p><section class="panel"><article v-for="i in items" :key="i.id" class="flex flex-wrap gap-3 p-4 border-b border-white/10"><div class="flex-1">{{i.title}} / {{i.size}} · {{money(i.price_cents)}}</div><button :disabled="form.processing||!enabled" @click="change(i.id,i.quantity-1)">−</button>{{i.quantity}}<button :disabled="form.processing||!enabled||i.quantity>=Math.min(i.stock,10)" @click="change(i.id,i.quantity+1)">+</button><button :disabled="form.processing||!enabled" @click="change(i.id,0)">Remove</button></article><p v-if="!items.length">Cart is empty.</p><p>Subtotal {{money(subtotal)}}</p><p>Shipping {{money(shipping)}}</p><p>Tax calculated at Stripe checkout.</p><p class="text-gold">Before tax {{money(subtotal+shipping)}}</p><button class="btn" :disabled="!items.length||!checkoutReady||!verified||checkout.processing" @click="checkout.post('/commerce/checkout')">Test Stripe checkout</button><Link v-if="!verified" href="/verify-email">Verify email</Link></section><Link href="/store">Continue shopping</Link></main></template>