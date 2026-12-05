import assert from 'node:assert/strict'
import {request} from 'node:https'
import {writeFileSync} from 'node:fs'
import {performance} from 'node:perf_hooks'
export async function acceptanceLoad(origin,previewPath,evidence){
  assert.equal(process.env.GITHUB_ACTIONS,'true')
  assert.equal(origin,'https://localhost:8443')
  assert.match(previewPath,/^\/preview\/\d+$/)
  const run=(path,range)=>new Promise((resolve,reject)=>{
    const start=performance.now()
    const req=request(origin+path,{method:'GET',rejectUnauthorized:false,agent:false,headers:range?{Range:'bytes=0-65535'}:{}},r=>{
      let bytes=0
      r.on('data',d=>{bytes+=d.length;if(bytes>4*1024*1024)req.destroy(new Error('Unexpected response size'))})
      r.on('error',reject)
      r.on('end',()=>resolve({status:r.statusCode,range:r.headers['content-range'],expected:r.headers['content-length'],bytes,ms:performance.now()-start}))
    })
    req.setTimeout(20000,()=>req.destroy(new Error('Request timeout')))
    req.on('error',reject);req.end()
  })
  const all=[]
  // Stay below the 120/minute same-IP preview throttle. 100 mixed requests
  // are not 100 real streaming listeners or a production capacity claim.
  for(const [count,audio] of [[50,50],[100,25]]){
    const results=await Promise.allSettled(Array.from({length:count},(_,i)=>run(i<audio?previewPath:['/','/music','/artists'][i%3],i<audio)))
    const valid=results.map((r,i)=>r.status==='fulfilled'&&(i<audio?r.value.status===206&&/^bytes 0-\d+\/\d+$/.test(r.value.range||'')&&r.value.bytes>0&&r.value.bytes<=65536&&Number(r.value.expected)===r.value.bytes:r.value.status===200&&r.value.bytes>0))
    const timings=results.filter(r=>r.status==='fulfilled').map(r=>r.value.ms).sort((a,b)=>a-b)
    const metrics={concurrent:count,audio_requests:audio,success:valid.filter(Boolean).length,p95_ms:timings.length?Math.round(timings[Math.ceil(timings.length*.95)-1]):null,max_ms:timings.length?Math.round(timings.at(-1)):null,statuses:results.map(r=>r.status==='fulfilled'?r.value.status:'transport_error'),scope:'synthetic single burst on disposable CI; not a capacity or continuous streaming test'}
    all.push(metrics)
    writeFileSync(evidence+'/acceptance-load.json',JSON.stringify(all,null,2))
    console.log('Load evidence: '+JSON.stringify(metrics))
    assert.equal(metrics.success,count,'Concurrent request failures')
    assert.ok(metrics.p95_ms<=10000,'CI p95 exceeded generous 10-second smoke budget')
  }
}
