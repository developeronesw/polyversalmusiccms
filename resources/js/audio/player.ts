import { reactive, readonly } from 'vue'
import { Howl } from 'howler'
import {telemetry} from './telemetry'

export type PreviewTrack={id:number,title:string,artist:string,artworkId:number|null,previewMs:number,full?:boolean,waveform?:readonly number[]}
type Repeat='off'|'all'|'one'
const state=reactive({
  queue:[] as PreviewTrack[],current:null as PreviewTrack|null,
  playing:false,loading:false,elapsed:0,duration:0,volume:0.8,
  shuffle:false,repeat:'off' as Repeat,error:'',
})
let audio:Howl|null=null
let generation=0
let analytics:ReturnType<typeof telemetry>|null=null
let order:number[]=[]
let cursor=-1
let ticker:ReturnType<typeof setInterval>|null=null

function releaseAudio(){
  analytics?.close();analytics=null
  generation++
  if(audio){audio.unload();audio=null}
  if(ticker!==null){clearInterval(ticker);ticker=null}
}
function tick(){
  if(!audio||!state.current)return
  const time=audio.seek()
  if(typeof time==='number'&&Number.isFinite(time)){state.elapsed=Math.min(state.duration,time);analytics?.tick(state.elapsed,state.playing)}
}
function load(index:number,autoplay:boolean){
  const item=state.queue[index]
  if(!item)return
  releaseAudio()
  state.current=item;state.elapsed=0;state.duration=item.previewMs/1000
  state.playing=false;state.loading=autoplay;state.error=''
  const epoch=generation
  const active=()=>generation===epoch
  const fail=()=>{if(!active())return;state.playing=false;state.loading=false;state.error='Preview unavailable. Try again.'}
  audio=new Howl({
    src:[(item.full?'/stream/':'/preview/')+item.id],format:['mp3'],html5:true,preload:false,volume:state.volume,
    onload:()=>{if(active()&&audio){const duration=audio.duration();if(Number.isFinite(duration)&&duration>0)state.duration=Math.min(item.full?item.previewMs/1000+1:45,duration)}},
    onplay:()=>{if(active()){if(!analytics)analytics=telemetry(item.id,item.full?'full':'preview');state.playing=true;state.loading=false;state.error=''}},
    onpause:()=>{if(active()){analytics?.reset();state.playing=false;state.loading=false;tick()}},
    onstop:()=>{if(active()){state.playing=false;state.loading=false;state.elapsed=0}},
    onend:()=>{if(active()){analytics?.close();analytics=null;state.playing=false;state.loading=false;state.elapsed=state.duration;if(state.repeat==='one'){seek(0);play()}else next(true)}},
    onloaderror:fail,onplayerror:fail,
  })
  ticker=setInterval(tick,250)
  if(autoplay)audio.play()
}
function play(){
  if(!state.current||!audio)return
  if(state.playing||state.loading)return
  if(state.error&&audio.state()==='unloaded'){const index=order[cursor];if(index!==undefined)load(index,true);return}
  if(state.elapsed>=state.duration)seek(0)
  state.error='';state.loading=true;audio.play()
}
function pause(){if(audio){audio.pause();state.loading=false;state.playing=false}}
function toggle(){if(state.playing||state.loading)pause();else play()}
function seek(value:number){
  if(!audio||!Number.isFinite(value)||audio.state()!=='loaded')return
  const target=Math.max(0,Math.min(state.duration,value))
  analytics?.reset();audio.seek(target);state.elapsed=target
}
function volume(value:number){
  if(!Number.isFinite(value))return
  state.volume=Math.max(0,Math.min(1,value));audio?.volume(state.volume)
}
function buildOrder(start:number){
  const rest=state.queue.map((_,i)=>i).filter(i=>i!==start)
  if(state.shuffle){
    for(let i=rest.length-1;i>0;i--){const j=Math.floor(Math.random()*(i+1));[rest[i],rest[j]]=[rest[j]!,rest[i]!]}
    order=[start,...rest];cursor=0
  }else{order=state.queue.map((_,i)=>i);cursor=start}
}
function startQueue(items:PreviewTrack[],id:number){
  const valid=items.filter(t=>Number.isSafeInteger(t.id)&&t.id>0&&Number.isFinite(t.previewMs)&&t.previewMs>0&&t.previewMs<=(t.full?3600000:45000))
  const index=valid.findIndex(t=>t.id===id)
  if(index<0)return
  // Preserve a track if the listener clicks it again in its existing queue.
  if(state.current?.id===id&&state.queue.length===valid.length&&state.queue.every((t,i)=>t.id===valid[i]?.id&&t.full===valid[i]?.full)){toggle();return}
  state.queue=valid.map(t=>({...t}));buildOrder(index);load(index,true)
}
function next(automatic=false){
  if(!state.current||!order.length)return
  if(cursor+1>=order.length){
    if(state.repeat!=='all'){if(automatic){state.playing=false;state.loading=false}return}
    cursor=0
  }else cursor++
  const index=order[cursor];if(index!==undefined)load(index,true)
}
function previous(){
  if(!state.current||!order.length)return
  if(state.elapsed>3||cursor<=0){seek(0);return}
  cursor--;const index=order[cursor];if(index!==undefined)load(index,true)
}
function toggleShuffle(){
  state.shuffle=!state.shuffle
  if(state.current){const i=state.queue.findIndex(t=>t.id===state.current?.id);if(i>=0)buildOrder(i)}
}
function cycleRepeat(){state.repeat=state.repeat==='off'?'all':state.repeat==='all'?'one':'off'}
function clear(){releaseAudio();state.current=null;state.queue=[];order=[];cursor=-1;state.elapsed=0;state.duration=0;state.playing=false;state.loading=false;state.error=''}
export const player={state:readonly(state),startQueue,play,pause,toggle,seek,volume,next,previous,toggleShuffle,cycleRepeat,clear}
