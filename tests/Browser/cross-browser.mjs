import assert from 'node:assert/strict'
import {chromium,firefox,webkit} from 'playwright'
import {mkdirSync,writeFileSync} from 'node:fs'
assert.equal(process.env.GITHUB_ACTIONS,'true')
const origin='https://localhost:8443',evidence='/tmp/polyversal-browser/evidence'
mkdirSync(evidence,{recursive:true})
const results=[]
for(const [name,engine] of [['chromium',chromium],['firefox',firefox],['webkit',webkit]]){
  const browser=await engine.launch({headless:true})
  try{
    const context=await browser.newContext({ignoreHTTPSErrors:true})
    const page=await context.newPage(),errors=[]
    page.on('pageerror',e=>errors.push(e.message))
    for(const width of [320,390,768,1366,1920]){
      await page.setViewportSize({width,height:900})
      for(const path of ['/','/music','/artists','/store','/login','/register']){
        const response=await page.goto(origin+path,{waitUntil:'domcontentloaded'})
        assert.ok(response&&response.status()===200,name+' '+path+' status '+response?.status())
        await page.locator('main').waitFor({state:'visible'})
        await page.evaluate(()=>document.fonts.ready)
        const size=await page.evaluate(()=>({scroll:document.documentElement.scrollWidth,width:innerWidth}))
        const fit=size.scroll<=size.width+1
        results.push({engine:name,width,path,status:response.status(),fit,...size})
        writeFileSync(evidence+'/cross-browser.json',JSON.stringify(results,null,2))
        assert.ok(fit,name+' overflow '+path+' '+width+': '+size.scroll)
        if(path==='/'&&[390,1366].includes(width))await page.screenshot({path:evidence+'/'+name+'-home-'+width+'.png'})
      }
    }
    assert.deepEqual(errors,[],name+' uncaught page errors')
    await context.close()
  }finally{await browser.close()}
}
console.log('PASS: '+results.length+' public-page viewport checks across Chromium, Firefox and WebKit.')
