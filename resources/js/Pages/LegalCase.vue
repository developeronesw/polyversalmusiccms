<script setup lang="ts">
import {csrfHeaders} from '../http/csrf'
import {computed,ref} from 'vue'
import {Link,router,useForm,usePage} from '@inertiajs/vue3'
const props=defineProps<{record:{id:number,kind:string,status:string,artist:string},documents:{id:number,kind:string,sha256:string,bytes:number}[],acceptance:{document_id:number,document_hash:string,accepted_at:string}|null,owner:boolean}>()
const base=computed(()=>(props.owner?'/admin':'/onboarding')+'/legal/'+props.record.id)
const kinds=computed(()=>props.owner?(props.record.kind==='ai'?['ownership']:['contract']):['id','w9'])
const upload=useForm({kind:kinds.value[0]||'',file:null as File|null,password:''})
const uploadBusy=ref(false),uploadError=ref(''),uploadStatus=ref('')
const uploadInput=ref<HTMLInputElement|null>(null)
async function submitUpload(event:Event){
 if(uploadBusy.value||!upload.file)return
 uploadBusy.value=true;uploadError.value='';uploadStatus.value=''
 // Submit the existing authorized form to its own private CMS endpoint.
 const body=new FormData(event.target as HTMLFormElement)
 let refreshing=false
 try{
  const response=await fetch(base.value+'/documents',{method:'POST',credentials:'same-origin',redirect:'error',cache:'no-store',headers:{Accept:'application/json',...csrfHeaders()},body})
  if(!response.headers.get('content-type')?.includes('application/json'))throw new Error('Unexpected response')
  const result=await response.json()
  if(response.status===422){
   const messages=Object.values(result.errors||{}).flat().filter((v):v is string=>typeof v==='string')
   uploadError.value=messages.join(' ')||'Document rejected. Check the file and password.'
   return
  }
  if(response.status!==201||result.stored!==true){
   uploadError.value=response.status===403||response.status===401?'Access denied. Verify your permissions and MFA.':'Upload did not complete. Refresh the case before retrying.'
   return
  }
  uploadStatus.value='Document encrypted and stored privately.'
  router.reload({only:['documents','acceptance'],onFinish:()=>{uploadBusy.value=false}})
  refreshing=true
 }catch{
  uploadError.value='Unable to verify the upload result. Refresh the case before retrying.'
 }finally{
  upload.reset('file','password')
  if(uploadInput.value)uploadInput.value.value=''
  if(!refreshing)uploadBusy.value=false
 }
}
const acceptance=useForm({signer:'',document_hash:'',consent:false,password:''})
const approval=useForm({reviewed:false,password:''})
const contract=computed(()=>props.documents.find(d=>d.kind==='contract'))
const password=ref(''),error=ref(''),busy=ref(false),page=usePage()
async function download(path:string,filename:string){error.value='';busy.value=true;try{const r=await fetch(base.value+path,{method:'POST',credentials:'same-origin',headers:{'Content-Type':'application/json','Accept':'application/json',...csrfHeaders()},body:JSON.stringify({password:password.value})});if(!r.ok||r.headers.get('content-type')?.includes('text/html')||!r.headers.get('content-disposition')?.startsWith('attachment'))throw Error('Download denied. Confirm your password and MFA.');const url=URL.createObjectURL(await r.blob());const a=document.createElement('a');a.href=url;const disposition=r.headers.get('content-disposition')||'';a.download=disposition.match(/filename="?([a-zA-Z0-9.-]+)"?/)?.[1]||filename;a.click();setTimeout(()=>URL.revokeObjectURL(url),1000)}catch(e){error.value=e instanceof Error?e.message:'Request failed'}finally{password.value='';busy.value=false}}
</script>
<template><main class="max-w-4xl mx-auto p-5"><Link :href="owner?'/admin/legal':'/onboarding'">← Legal workspace</Link><h1 class="text-3xl my-4">{{record.artist}} · Legal Docs</h1><p>{{record.kind}} · {{record.status}}</p><p class="text-gold">Private documents. Download only on a trusted device.</p><p v-if="page.props.flash" role="status">{{page.props.flash}}</p><section class="panel grid gap-3 my-4"><h2>Stored documents</h2><label class="field">Confirm password to download<input v-model="password" type="password" autocomplete="current-password"></label><div v-for="d in documents" :key="d.id" class="flex flex-wrap gap-3 border-b border-white/10 p-2"><span class="flex-1">{{d.kind}} · {{d.bytes}} bytes</span><button :disabled="busy||!password" @click="download('/documents/'+d.id+'/download','document')">Download</button></div><button v-if="props.acceptance" :disabled="busy||!password" @click="download('/receipt','receipt.json')">Download acceptance receipt</button><p v-if="error" role="alert">{{error}}</p></section><form v-if="record.status==='claimed'" class="panel grid gap-3 my-4" @submit.prevent="submitUpload"><h2>Upload legal document</h2><label class="field">Document type<select name="kind" aria-label="Document type" v-model="upload.kind"><option v-for="k in kinds" :key="k" :value="k">{{k}}</option></select></label><label class="field">PDF or ID image<input name="file" ref="uploadInput" type="file" accept=".pdf,.jpg,.jpeg,.png" @change="upload.file=($event.target as HTMLInputElement).files?.[0]||null" required></label><label class="field">Confirm password<input name="password" v-model="upload.password" type="password" autocomplete="current-password" required></label><p v-if="uploadError" class="text-red-300" role="alert">{{uploadError}}</p><p v-if="uploadStatus" class="text-gold" role="status">{{uploadStatus}}</p><button class="btn" :disabled="uploadBusy||!upload.file">{{uploadBusy?'Uploading…':'Encrypt and store'}}</button></form><form v-if="!owner&&contract&&!props.acceptance&&record.status==='claimed'" class="panel grid gap-3 my-4" @submit.prevent="acceptance.document_hash=contract.sha256;acceptance.post(base+'/accept',{onFinish:()=>acceptance.reset('password','signer')})"><h2>Electronic contract acceptance</h2><p>Download and read the exact contract before accepting. Document digest: <span class="break-all">{{contract.sha256}}</span></p><label class="field">Typed legal name<input v-model="acceptance.signer" required autocomplete="off"></label><label><input v-model="acceptance.consent" type="checkbox"> I reviewed this exact document and consent to electronic acceptance.</label><label class="field">Confirm password<input v-model="acceptance.password" type="password" autocomplete="current-password" required></label><p v-for="(e,k) in acceptance.errors" :key="k">{{e}}</p><button class="btn" :disabled="acceptance.processing||!acceptance.consent">Record acceptance</button></form><form v-if="owner&&record.status==='claimed'" class="panel grid gap-3" @submit.prevent="approval.post(base+'/approve',{onFinish:()=>approval.reset('password','reviewed')})"><h2>Owner review</h2><label><input v-model="approval.reviewed" type="checkbox"> I manually reviewed the required original documents and acceptance or AI ownership evidence.</label><label class="field">Confirm password<input v-model="approval.password" type="password" required autocomplete="current-password"></label><p v-for="(e,k) in approval.errors" :key="k">{{e}}</p><button class="btn" :disabled="approval.processing||!approval.reviewed">Approve case</button></form></main></template>