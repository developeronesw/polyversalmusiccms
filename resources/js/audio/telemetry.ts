// Best-effort analytics; never used to authorize playback or calculate payments.
export function telemetry(track:number,mode:'preview'|'full'){
  let token:string|null=null,closed=false,sequence=0,heard=0,lastPosition:number|null=null,lastWall=0,sentAt=0
  const post=async(path:string,data:object)=>{
    try{
      const r=await fetch(path,{method:'POST',credentials:'same-origin',headers:{'Content-Type':'application/json','Accept':'application/json','X-CSRF-TOKEN':document.querySelector<HTMLMetaElement>('meta[name=csrf-token]')?.content||''},body:JSON.stringify(data)})
      return r.ok?await r.json():null
    }catch{return null}
  }
  void post('/playback/start',{track_id:track,mode}).then(d=>{if(!closed&&typeof d?.token==='string')token=d.token})
  function send(){if(token){void post('/playback/progress',{play_token:token,sequence:++sequence,listened_ms:Math.min(3600000,Math.floor(heard))})}}
  return {
    tick(position:number,playing:boolean){
      const now=performance.now()
      if(playing&&lastPosition!==null&&position>=lastPosition&&position-lastPosition<=2)heard+=Math.min((position-lastPosition)*1000,Math.max(0,now-lastWall))
      lastPosition=playing?position:null;lastWall=now
      if(token&&now-sentAt>=10000){sentAt=now;send()}
    },
    reset(){lastPosition=null},
    close(){if(!closed)send();closed=true;token=null;lastPosition=null}
  }
}
