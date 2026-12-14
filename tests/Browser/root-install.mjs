import assert from 'node:assert/strict'
import { execFileSync } from 'node:child_process'
import { mkdirSync, writeFileSync } from 'node:fs'
import { createHmac } from 'node:crypto'
import { chromium } from 'playwright'
import {acceptanceLoad} from './acceptance-load.mjs'

const origin='https://localhost:8443'
const root='/var/www/polyversal'
const evidence='/tmp/polyversal-browser/evidence'
const ownerPassword='Testing-only-Web-Owner-12345'
const logo=Buffer.from('iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAQAAAC1HAwCAAAAC0lEQVR42mP8/x8AAwMCAO+jWZkAAAAASUVORK5CYII=','base64')
const browser=await chromium.launch({headless:true})
const context=await browser.newContext({ignoreHTTPSErrors:true,viewport:{width:1440,height:900}})
const page=await context.newPage()
const errors=[]
page.on('pageerror',e=>errors.push(e.message))
mkdirSync(evidence,{recursive:true})
async function visible(locator){await locator.waitFor({state:'visible',timeout:30000})}
async function fill(label,value){await page.getByLabel(label,{exact:true}).fill(value)}
async function denied(path){const r=await context.request.get(origin+path,{maxRedirects:0});assert.ok([403,404].includes(r.status()),path+' returned '+r.status())}
function totp(secret){
  const chars='ABCDEFGHIJKLMNOPQRSTUVWXYZ234567'
  const bits=[...secret].map(c=>chars.indexOf(c).toString(2).padStart(5,'0')).join('')
  const key=Buffer.from(bits.match(/.{8}/g).map(s=>parseInt(s,2)))
  const counter=Buffer.alloc(8);counter.writeBigUInt64BE(BigInt(Math.floor(Date.now()/30000)))
  const hash=createHmac('sha1',key).update(counter).digest()
  return String((hash.readUInt32BE(hash[19]&15)&0x7fffffff)%1000000).padStart(6,'0')
}
try {
  await page.goto(origin)
  await page.waitForURL('**/setup')
  await visible(page.getByRole('heading',{name:'Welcome to your label.'}))
  for (const path of ['/.env','/data/.env','/data/setup-key.txt','/data/setup-key.hash','/vendor/autoload.php','/storage/logs/laravel.log','/bootstrap/app.php','/public/index.php','/composer.json','/bin/first-visit.php']) await denied(path)
  await page.screenshot({path:evidence+'/setup-desktop.png'})
  const key=execFileSync('sudo',['cat',root+'/data/setup-key.txt'],{encoding:'utf8'}).trim()
  assert.match(key,/^[a-f0-9]{64}$/)
  await fill('One-time setup key','incorrect-setup-key')
  await fill('Site name','Polyversal Browser QA')
  await fill('HTTPS domain',origin)
  await fill('Empty database name','polyversal_web_ci')
  await fill('Database username','polyversal')
  await fill('Database password','ci-disposable-password')
  await fill('Name','QA Owner')
  await fill('Username','browserowner')
  await fill('Email','owner@example.test')
  await fill('Password (14+ characters)',ownerPassword)
  await fill('Confirm password',ownerPassword)
  await page.getByLabel('Official logo (optional)',{exact:true}).setInputFiles({name:'qa-logo.png',mimeType:'image/png',buffer:logo})
  await page.getByLabel('Login artwork (optional)',{exact:true}).setInputFiles({name:'qa-art.png',mimeType:'image/png',buffer:logo})
  await page.getByRole('button',{name:'Initialize Polyversal Music CMS'}).click()
  await visible(page.getByText('Invalid or unavailable installation key.'))
  await fill('One-time setup key',key)
  await page.getByRole('button',{name:'Initialize Polyversal Music CMS'}).click()
  await page.waitForURL('**/login',{timeout:60000})
  assert.equal((await context.request.get(origin+'/setup')).status(),404)
  assert.equal((await context.request.get(origin+'/branding/logo')).status(),200)
  assert.equal((await context.request.get(origin+'/branding/login-art')).status(),200)
  await denied('/data/installation.enc')
  await denied('/data/.env')
  execFileSync('sudo',['test','!','-f',root+'/data/setup-key.txt'])
  execFileSync('sudo',['test','!','-f',root+'/data/setup-key.hash'])
  await page.screenshot({path:evidence+'/login-desktop.png'})
  await fill('Email address or username','browserowner')
  await fill('Password',ownerPassword)
  await page.getByRole('button',{name:/Sign in to Label Control/}).click()
  await page.waitForURL('**/security')
  await visible(page.getByRole('heading',{name:'Set up your authenticator'}))
  const secret=(await page.locator('form code').innerText()).trim()
  assert.match(secret,/^[A-Z2-7]{32}$/)
  await fill('Confirm account password',ownerPassword)
  await fill('Authenticator code',totp(secret))
  await page.getByRole('button',{name:'Verify',exact:true}).click()
  await visible(page.getByRole('heading',{name:'Access verified'}))
  const codes=await page.locator('section code').allTextContents()
  assert.equal(codes.length,8)
  // A synthetic single-use recovery code for the isolated restore rehearsal only; never an artifact.
  writeFileSync('/tmp/polyversal-browser/restore-code',codes[0].trim(),{mode:0o600,flag:'wx'})
  writeFileSync('/tmp/polyversal-browser/upgrade-code',codes[1].trim(),{mode:0o600,flag:'wx'})
  writeFileSync('/tmp/polyversal-browser/legal-code',codes[2].trim(),{mode:0o600,flag:'wx'})
  // Never save the enrollment secret or recovery codes to screenshots or logs.
  await page.getByRole('link',{name:'Continue to workspace'}).click()
  await page.waitForURL('**/admin')
  await visible(page.getByRole('heading',{name:'Release & Campaign Studio',exact:true}))
  await page.screenshot({path:evidence+'/dashboard-desktop.png'})
  // Catalog and public-site browser flow using only synthetic records.
  await page.goto(origin+'/admin/catalog?view=artists')
  await visible(page.getByRole('heading',{name:'Create artist profile'}))
  await fill('Artist name','Browser QA Artist')
  await fill('Genre','R&B')
  await page.getByLabel('Artist type',{exact:true}).selectOption('ai')
  await page.getByRole('button',{name:'Save Changes',exact:true}).click()
  await visible(page.getByText('Artist profile saved.'))
  await page.getByRole('link',{name:'Upload Media',exact:true}).click()
  await page.getByLabel('Artist',{exact:true}).selectOption({label:'Browser QA Artist'})
  await page.getByLabel('Image (JPG, PNG, WebP)',{exact:true}).setInputFiles({name:'browser-art.png',mimeType:'image/png',buffer:logo})
  await page.getByRole('button',{name:'Upload to library'}).click()
  await visible(page.getByText('Artwork added to the Media Library.'))
  await page.getByRole('link',{name:'artists',exact:true}).click()
  await page.waitForURL(url=>url.pathname==='/admin/catalog'&&url.searchParams.get('view')==='artists')
  await page.getByRole('button',{name:'Edit artist Browser QA Artist',exact:true}).click()
  await visible(page.getByRole('heading',{name:'Edit Artist Profile',exact:true}))
  await page.getByLabel('Profile artwork',{exact:true}).selectOption({label:'browser-art.png'})
  await page.getByLabel('Publish profile on public roster',{exact:true}).check()
  await page.getByRole('button',{name:'Save Changes',exact:true}).click()
  await visible(page.getByText('Artist profile saved.'))
  await page.locator('.pr-portrait img').waitFor()
  await page.waitForFunction(()=>document.querySelector('.pr-portrait img')?.naturalWidth>0)
  await page.screenshot({path:evidence+'/artist-roster-desktop.png',fullPage:true})
  const guest=await browser.newContext({ignoreHTTPSErrors:true,viewport:{width:1440,height:900}})
  try {
    const publicPage=await guest.newPage()
    publicPage.on('pageerror',e=>errors.push(e.message))
    await publicPage.goto(origin+'/artists/browser-qa-artist')
    await publicPage.getByRole('heading',{name:'Browser QA Artist',exact:true}).waitFor()
    await publicPage.locator('.pm-profile img').waitFor()
    await publicPage.waitForFunction(()=>{const img=document.querySelector('.pm-profile img');return img instanceof HTMLImageElement&&img.complete&&img.naturalWidth>0})
    assert.ok(await publicPage.locator('.pm-profile img').evaluate(img=>img.complete&&img.naturalWidth>0))
    await publicPage.goto(origin+'/')
    await publicPage.getByRole('heading',{name:'Browser QA Artist',exact:true}).waitFor()
    await publicPage.screenshot({path:evidence+'/public-home-desktop.png'})
    for(const width of [768,390,320]){
      await publicPage.setViewportSize({width,height:900})
      assert.ok(await publicPage.evaluate(()=>document.documentElement.scrollWidth<=window.innerWidth+1),'Public home overflow at '+width)
    }
    await publicPage.setViewportSize({width:390,height:900})
    await publicPage.getByRole('button',{name:'Toggle navigation'}).click()
    await publicPage.locator('.pm-mobile-nav').getByRole('link',{name:'Artists',exact:true}).click()
    await publicPage.waitForURL('**/artists')
    await publicPage.getByRole('heading',{name:'Behind the sound.'}).waitFor()
    await publicPage.screenshot({path:evidence+'/public-roster-mobile.png'})
  } finally {await guest.close()}
  console.log('PASS: browser artist creation, artwork upload, public profile publication, guest roster and mobile navigation.')
  // Full audio path: synthetic PCM -> upload -> real Redis worker -> publish -> public player.
  const wave=Buffer.alloc(44+16000*60)
  wave.write('RIFF',0);wave.writeUInt32LE(wave.length-8,4);wave.write('WAVEfmt ',8)
  wave.writeUInt32LE(16,16);wave.writeUInt16LE(1,20);wave.writeUInt16LE(1,22)
  wave.writeUInt32LE(8000,24);wave.writeUInt32LE(16000,28);wave.writeUInt16LE(2,32)
  wave.writeUInt16LE(16,34);wave.write('data',36);wave.writeUInt32LE(wave.length-44,40)
  for(let i=0;i<480000;i++)wave.writeInt16LE(Math.round(300*Math.sin(i*2*Math.PI*440/8000)),44+i*2)
  await page.goto(origin+'/admin/catalog?view=releases')
  await page.getByLabel('Artist',{exact:true}).selectOption({label:'Browser QA Artist'})
  await fill('Title','Browser QA Release')
  await page.getByLabel('Cover artwork',{exact:true}).selectOption({label:'browser-art.png'})
  await page.getByRole('button',{name:'Save draft',exact:true}).click()
  await visible(page.getByText('Release draft saved.'))
  await page.getByRole('button',{name:/Browser QA Release/}).click()
  await page.getByRole('link',{name:/Manage tracks/}).click()
  await visible(page.getByRole('heading',{name:'Upload original track'}))
  const trackPage=page.url()
  for(const [position,title] of [[1,'Preview one'],[2,'Preview two']]){
    await fill('Track title',title)
    await fill('Track number',String(position))
    await page.getByLabel('Audio file',{exact:true}).setInputFiles({name:'fixture.wav',mimeType:'audio/wav',buffer:wave})
    await page.getByRole('button',{name:'Upload track',exact:true}).click()
    await visible(page.getByText('Track uploaded for audio processing.'))
    await page.getByText(position+'. '+title,{exact:true}).waitFor()
    execFileSync('sudo',['-u','www-data','/usr/bin/php8.3','artisan','queue:work','redis','--queue=default','--once','--tries=1','--timeout=80'],{cwd:root,timeout:100000})
    await page.getByRole('button',{name:'Refresh processing status'}).click()
    await page.waitForFunction(n=>Array.from(document.querySelectorAll('article')).filter(a=>a.textContent.includes('ready')).length===n,position)
  }
  // Dollar input must round-trip through integer-cent persistence, including disabled downloads.
  await fill('Album download price (USD)','9.99')
  await fill('Preview one — download price (USD)','1.99')
  await fill('Preview two — download price (USD)','')
  const pricingRequest=page.waitForRequest(r=>r.url().endsWith('/pricing')&&r.method()==='POST')
  await page.getByRole('button',{name:'Save pricing',exact:true}).click()
  const submitted=(await pricingRequest).postDataJSON()
  assert.equal(submitted.download_cents,999)
  assert.equal(submitted.tracks[0].download_cents,199)
  assert.equal(submitted.tracks[1].download_cents,null)
  await visible(page.getByText('Music pricing saved.'))
  await page.reload()
  assert.equal(await page.getByLabel('Album download price (USD)',{exact:true}).inputValue(),'9.99')
  assert.equal(await page.getByLabel('Preview one — download price (USD)',{exact:true}).inputValue(),'1.99')
  assert.equal(await page.getByLabel('Preview two — download price (USD)',{exact:true}).inputValue(),'')
  await fill('Album download price (USD)','9.999')
  await page.getByRole('button',{name:'Save pricing',exact:true}).click()
  await visible(page.getByText('Enter prices from $0.01 to $1,000.00 with at most two decimal places, or leave blank.'))
  await page.reload()
  await visible(page.getByText('Ready: Release cover artwork is assigned'))
  await page.getByLabel('I confirm the label or artist has permission to publish this release.').check()
  await page.getByRole('button',{name:'Publish release',exact:true}).click()
  await visible(page.getByText('Release publication status updated.'))
  const listener=await browser.newContext({ignoreHTTPSErrors:true,viewport:{width:1440,height:900}})
  let previewPath=''
  try{
    const publicPage=await listener.newPage()
    publicPage.on('pageerror',e=>errors.push(e.message))
    await publicPage.goto(origin+'/music/browser-qa-artist/browser-qa-release')
    await publicPage.getByRole('heading',{name:'Browser QA Release',exact:true}).waitFor()
    const request=publicPage.waitForRequest(r=>r.url().includes('/preview/')&&r.method()==='GET')
    await publicPage.getByRole('button',{name:'Play preview: Preview one',exact:true}).click()
    previewPath=new URL((await request).url()).pathname
    const player=publicPage.getByRole('region',{name:'Continuous music player'})
    await player.getByRole('button',{name:'Pause',exact:true}).waitFor()
    await player.locator('.pm-player-waveform rect').first().waitFor()
    assert.equal(await player.locator('.pm-player-waveform rect').count(),100)
    await publicPage.waitForFunction(()=>Number(document.querySelector('input[aria-label="Playback position"]')?.value)>0.1)
    const time=Number(await player.getByLabel('Playback position').inputValue())
    await publicPage.locator('.pm-header').getByRole('link',{name:'Artists',exact:true}).click()
    await publicPage.waitForURL('**/artists')
    await player.getByText('Preview one',{exact:true}).waitFor()
    await publicPage.waitForFunction(t=>Number(document.querySelector('input[aria-label="Playback position"]')?.value)>t,time)
    await player.getByRole('button',{name:'Pause',exact:true}).click()
    await player.getByRole('button',{name:'Play',exact:true}).waitFor()
    await player.getByRole('button',{name:'Next track'}).click()
    await player.getByText('Preview two',{exact:true}).waitFor()
    await publicPage.waitForFunction(()=>Number(document.querySelector('input[aria-label="Playback position"]')?.value)>0.1)
    await player.getByRole('button',{name:'Shuffle'}).click()
    assert.equal(await player.getByRole('button',{name:'Shuffle'}).getAttribute('aria-pressed'),'true')
    await player.getByRole('button',{name:'Repeat: off'}).click()
    await player.getByRole('button',{name:'Repeat: all'}).waitFor()
    for(const width of [768,390,320]){
      await publicPage.setViewportSize({width,height:900})
      assert.ok(await publicPage.evaluate(()=>document.documentElement.scrollWidth<=innerWidth+1),'Player overflow at '+width)
    }
    await publicPage.screenshot({path:evidence+'/public-player-mobile.png'})
    await player.getByRole('button',{name:'Close player'}).click()
    await player.waitFor({state:'hidden'})
  }finally{await listener.close()}
  assert.ok(previewPath.startsWith('/preview/'))
  // Bounded concurrent preview delivery smoke test on the disposable loopback server.
  const loadClients=await Promise.all(Array.from({length:12},()=>browser.newContext({ignoreHTTPSErrors:true})))
  const durations=[]
  let transferred=0
  try{
    const results=await Promise.all(loadClients.map(async client=>{
      const started=performance.now()
      const response=await client.request.get(origin+previewPath,{headers:{Range:'bytes=0-65535'},timeout:15000})
      const bytes=await response.body()
      assert.equal(response.status(),206)
      assert.match(response.headers()['content-range'],/^bytes 0-\d+\/\d+$/)
      assert.ok(bytes.length>0&&bytes.length<=65536)
      assert.equal(Number(response.headers()['content-length']),bytes.length)
      return {ms:performance.now()-started,bytes:bytes.length}
    }))
    for(const result of results){durations.push(result.ms);transferred+=result.bytes}
    durations.sort((a,b)=>a-b)
    const metrics={clients:12,successful:12,bytes:transferred,p95_ms:Math.round(durations[Math.ceil(durations.length*.95)-1]),max_ms:Math.round(durations.at(-1)),scope:'loopback synthetic preview range requests; not production capacity'}
    writeFileSync(evidence+'/preview-concurrency.json',JSON.stringify(metrics,null,2))
    console.log('PASS: 12 concurrent preview range responses. '+JSON.stringify(metrics))
  }finally{await Promise.all(loadClients.map(client=>client.close()))}
  await acceptanceLoad(origin,previewPath,evidence)
  await page.goto(trackPage)
  await page.getByRole('button',{name:'Remove from public catalog (label hold)'}).click()
  await visible(page.getByText('Release publication status updated.'))
  assert.equal((await context.request.get(origin+previewPath)).status(),404)
  console.log('PASS: real browser audio upload, Redis FFmpeg worker, publication, persistent Howler playback, mobile controls and label takedown.')
  // Website studio: create a public page, reorder its blocks, curate a campaign and link the page.
  await page.goto(origin+'/admin/website?view=pages')
  await fill('Page title','Browser QA Story')
  await fill('Page slug','browser-qa-story')
  await page.getByRole('button',{name:'Add content block'}).click()
  await fill('Block 1 text','First QA block')
  await page.getByRole('button',{name:'Add content block'}).click()
  await fill('Block 2 text','Second QA block')
  await page.getByRole('button',{name:'Move block 2 up'}).click()
  await page.getByRole('button',{name:'Add Custom HTML',exact:true}).click()
  await fill('Block 3 text','<style>.qa{color:rgb(228,190,119)}</style><h2 class="qa" onclick="window.parent.__pvHtmlAttack=true">Custom markup QA</h2><script>window.parent.__pvHtmlAttack=true</script><form><input name="password"></form><img src="https://example.invalid/pv-html-test.png">')
  await page.getByLabel('Show HTML preview',{exact:true}).check()
  const htmlPreview=page.frameLocator('iframe[title="Custom HTML block"]')
  await htmlPreview.getByRole('heading',{name:'Custom markup QA'}).waitFor()
  assert.equal(await htmlPreview.locator('script,form,input,[onclick]').count(),0)
  assert.equal(await page.evaluate(()=>window.__pvHtmlAttack),undefined)
  assert.equal(await htmlPreview.getByRole('heading',{name:'Custom markup QA'}).evaluate(el=>getComputedStyle(el).color),'rgb(228, 190, 119)')
  await page.getByLabel('Publish page',{exact:true}).check()
  await page.getByRole('button',{name:'Save custom page'}).click()
  await visible(page.getByText('Custom page saved.'))
  await page.goto(origin+'/admin/website?view=slides')
  await page.getByRole('button',{name:'Add campaign'}).click()
  await fill('Headline override','Browser QA Campaign')
  await fill('Description','A curated public artist campaign')
  await page.getByRole('button',{name:'Save website content'}).click()
  await visible(page.getByText('Website content saved.'))
  await page.goto(origin+'/admin/website?view=navigation')
  // Replace the About link; maintain the existing approved menu capacity.
  const labels=page.getByLabel('Menu label',{exact:true})
  const n=await labels.count()
  let about=-1
  for(let i=0;i<n;i++){if(await labels.nth(i).inputValue()==='About'){about=i;break}}
  assert.ok(about>=0,'Default About menu item missing')
  await page.getByLabel('Destination',{exact:true}).nth(about).selectOption({label:'Browser QA Story'})
  await labels.nth(about).fill('Label story')
  await page.getByRole('button',{name:'Save website content'}).click()
  await visible(page.getByText('Website content saved.'))
  const visitor=await browser.newContext({ignoreHTTPSErrors:true,viewport:{width:1440,height:900}})
  try{
    const publicPage=await visitor.newPage()
    publicPage.on('pageerror',e=>errors.push(e.message))
    await publicPage.goto(origin+'/')
    await publicPage.getByRole('heading',{name:'Browser QA Campaign',exact:true}).waitFor()
    await publicPage.locator('.pm-header').getByRole('link',{name:'Label story',exact:true}).click()
    await publicPage.waitForURL('**/pages/browser-qa-story')
    await publicPage.getByRole('heading',{name:'Browser QA Story'}).waitFor()
    const blocks=await publicPage.locator('main > section').filter({hasNot:publicPage.locator('iframe')}).allTextContents()
    assert.deepEqual(blocks.map(s=>s.trim()),['Second QA block','First QA block'])
    const frame=publicPage.locator('iframe[title="Custom HTML block"]')
    assert.equal(await frame.getAttribute('sandbox'),'')
    await publicPage.frameLocator('iframe[title="Custom HTML block"]').getByRole('heading',{name:'Custom markup QA'}).waitFor()
    assert.equal(await publicPage.frameLocator('iframe[title="Custom HTML block"]').locator('script,form,input,[onclick]').count(),0)
    assert.equal(await publicPage.evaluate(()=>window.__pvHtmlAttack),undefined)
    await publicPage.screenshot({path:evidence+'/custom-page.png'})
  }finally{await visitor.close()}
  await page.screenshot({path:evidence+'/website-navigation.png'})
  console.log('PASS: website studio page creation, block reordering, curated campaign and public navigation.')
  // Video and multimedia blocks: use a local response for the third-party iframe, not live YouTube.
  await page.goto(origin+'/admin/catalog/videos')
  await page.getByLabel('Artist',{exact:true}).selectOption({label:'Browser QA Artist'})
  await fill('Video title','Browser QA Video')
  await fill('YouTube URL or ID','https://youtu.be/AbCdEf123_-')
  await page.getByLabel('Publish video',{exact:true}).check()
  await page.getByLabel('Feature on homepage',{exact:true}).check()
  await page.getByRole('button',{name:'Save video',exact:true}).click()
  await visible(page.getByText('Video saved.'))
  await page.goto(origin+'/admin/website?view=pages')
  await fill('Page title','Multimedia QA')
  await fill('Page slug','multimedia-qa')
  await page.getByRole('button',{name:'Add content block',exact:true}).click()
  await page.getByLabel('Block 1 type',{exact:true}).selectOption('video')
  await page.getByLabel('Block 1 target',{exact:true}).selectOption({label:'Browser QA Video'})
  await page.getByRole('button',{name:'Add content block',exact:true}).click()
  await page.getByLabel('Block 2 type',{exact:true}).selectOption('artist_image')
  await page.getByLabel('Block 2 target',{exact:true}).selectOption({label:'Browser QA Artist'})
  await page.getByLabel('Publish page',{exact:true}).check()
  await page.getByRole('button',{name:'Save custom page',exact:true}).click()
  await visible(page.getByText('Custom page saved.'))
  const fan=await browser.newContext({ignoreHTTPSErrors:true,viewport:{width:390,height:900}})
  try{
    await fan.route('https://www.youtube-nocookie.com/**',route=>route.fulfill({status:200,contentType:'text/html',body:'<!doctype html><p>Local video fixture</p>'}))
    const fanPage=await fan.newPage()
    fanPage.on('pageerror',e=>errors.push(e.message))
    await fanPage.goto(origin+'/pages/multimedia-qa')
    await fanPage.getByRole('heading',{name:'Multimedia QA'}).waitFor()
    assert.equal(await fanPage.locator('.pm-video iframe').count(),0)
    await fanPage.getByRole('button',{name:/Browser QA Video/}).click()
    await fanPage.locator('.pm-video iframe').waitFor()
    assert.match(await fanPage.locator('.pm-video iframe').getAttribute('src'),/^https:\/\/www\.youtube-nocookie\.com\/embed\/AbCdEf123_-/)
    await fanPage.goto(origin+'/register')
    await fanPage.getByLabel('Name',{exact:true}).fill('Browser Listener')
    await fanPage.getByLabel('Username',{exact:true}).fill('browserlistener')
    await fanPage.getByLabel('Email address',{exact:true}).fill('listener@example.test')
    await fanPage.getByLabel('Password',{exact:true}).fill('Testing-only-browser-listener-123')
    await fanPage.getByLabel('Confirm password',{exact:true}).fill('Testing-only-browser-listener-123')
    await fanPage.getByRole('button',{name:'Create listener account'}).click()
    await fanPage.waitForURL('**/account')
    await fanPage.getByRole('heading',{name:'Your account.'}).waitFor()
    await fanPage.getByLabel('Display name',{exact:true}).fill('Updated Browser Listener')
    await fanPage.getByRole('button',{name:'Save profile'}).click()
    await fanPage.getByText('Profile updated.').waitFor()
    assert.equal((await fan.request.get(origin+'/admin')).status(),403)
    assert.equal((await fan.request.get(origin+'/artist')).status(),403)
    await fanPage.screenshot({path:evidence+'/listener-account-mobile.png'})
    await fanPage.goto(origin+'/commerce')
    await fanPage.getByRole('heading',{name:'Wallet & music library'}).waitFor()
    assert.equal(await fanPage.getByRole('button',{name:'Add credits'}).isDisabled(),true)
    await fanPage.goto(origin+'/cart')
    await fanPage.getByRole('heading',{name:'Shopping cart'}).waitFor()
    assert.equal(await fanPage.getByRole('button',{name:'Test Stripe checkout'}).isDisabled(),true)
    await fanPage.goto(origin+'/store')
    await fanPage.getByRole('heading',{name:'Exclusive merchandise.'}).waitFor()
    await fanPage.goto(origin+'/account')
    await fanPage.getByRole('heading',{name:'Your account.'}).waitFor()
    await fanPage.getByRole('button',{name:'Sign out'}).click()
    await fanPage.waitForURL('**/login')
  }finally{await fan.close()}
  console.log('PASS: multimedia blocks, click-to-load YouTube URL (mocked provider), listener registration, profile edit and privilege denial.')
  // Authenticated browser context, deliberately omit the CSRF token.
  const rejected=await context.request.post(origin+'/admin/settings',{data:{name:'Forbidden cross-site mutation'},headers:{Origin:'https://cross-site.invalid','Sec-Fetch-Site':'cross-site'},maxRedirects:0})
  assert.ok([403,419].includes(rejected.status()),'Cross-site mutation was not rejected: '+rejected.status())
  const security=await context.request.get(origin+'/admin')
  assert.equal(security.headers()['x-content-type-options'],'nosniff')
  assert.equal(security.headers()['x-frame-options'],'DENY')
  assert.match(security.headers()['content-security-policy'],/frame-ancestors 'none'/)
  for(const path of ['/data%2f.env','/storage%2flogs%2flaravel.log','/vendor%2fautoload.php','/data/legal-docs/qa.enc'])await denied(path)
  console.log('PASS: cross-site mutation rejected, browser security headers, encoded private paths denied.')
  await page.goto(origin+'/admin/settings')
  await visible(page.getByRole('heading',{name:'Global Settings'}))
  await fill('Site name','Polyversal QA Preserved')
  await fill('Timezone (IANA)','UTC')
  await page.getByRole('button',{name:'Save settings'}).click()
  await visible(page.getByText('Settings saved.'))
  execFileSync('sudo',['systemctl','restart','php8.3-fpm'])
  await page.reload()
  await visible(page.getByRole('heading',{name:'Global Settings'}))
  assert.equal(await page.getByLabel('Site name',{exact:true}).inputValue(),'Polyversal QA Preserved')
  assert.equal(await page.getByLabel('Timezone (IANA)',{exact:true}).inputValue(),'UTC')
  await page.goto(origin+'/admin/updates')
  await visible(page.getByRole('heading',{name:'Software Updates'}))
  assert.ok(await page.getByRole('button',{name:'Verify & download release'}).isDisabled())
  // Click every available label sidebar destination in a real browser.
  const menuTargets=[
    ['Overview','/admin','Release & Campaign Studio'],
    ['Artists','/admin/catalog?view=artists','Artist Roster'],
    ['Releases & tracks','/admin/catalog?view=releases','Catalog management'],
    ['Videos','/admin/catalog/videos','Video management'],
    ['Media library','/admin/catalog?view=media','Catalog management'],
    ['Homepage & sliders','/admin/website?view=slides','Website content management'],
    ['Featured content','/admin/website?view=featured','Website content management'],
    ['Custom pages','/admin/website?view=pages','Website content management'],
    ['Navigation','/admin/website?view=navigation','Website content management'],
    ['Merchandise','/admin/catalog/merch','Merchandise studio'],
    ['Orders & inventory','/admin/orders','Test merchandise orders'],
    ['Users & permissions','/admin/users',null],
    ['System & audit logs','/admin/audit','System & audit logs'],
  ]
  await page.setViewportSize({width:1440,height:900})
  await page.goto(origin+'/admin')
  await page.locator('.pv-menu button').first().waitFor()
  const actual=await page.locator('.pv-menu button').allTextContents()
  assert.deepEqual(actual.map(s=>s.trim()).sort(),menuTargets.map(t=>t[0]).sort())
  for(const [name,path,heading] of menuTargets){
    await page.goto(origin+'/admin')
    await page.locator('.pv-menu').getByRole('button',{name,exact:true}).click()
    await page.waitForURL(url=>url.pathname+url.search===path)
    if(heading)await page.getByRole('heading',{name:heading,exact:true}).waitFor()
    await page.locator('.pv-admin .pv-sidebar').waitFor({state:'visible'})
    assert.equal(await page.locator('.pv-sidebar').count(),1,'Expected one shared sidebar')
    assert.ok(!(await page.locator('body').innerText()).includes('This workspace is reserved'))
  }
  for(const [name,path] of [['Catalog','/admin/catalog?view=releases'],['Website','/admin/website?view=slides']]){
    await page.goto(origin+'/admin')
    await page.locator('.pv-tabs').getByRole('link',{name,exact:true}).click()
    await page.waitForURL(url=>url.pathname+url.search===path)
  }
  await page.goto(origin+'/admin')
  await page.locator('.pv-side-foot').getByRole('link',{name:/Artist workspace/}).click()
  await page.waitForURL('**/artist')
  await page.locator('.pv-menu button').first().waitFor()
  const artistTargets=[['Overview','/artist'],['Artist profile','/artist/catalog?view=artists'],['Releases & tracks','/artist/catalog?view=releases'],['Videos','/artist/catalog/videos'],['Media library','/artist/catalog?view=media'],['Merchandise','/artist/catalog/merch']]
  assert.deepEqual((await page.locator('.pv-menu button').allTextContents()).map(s=>s.trim()).sort(),artistTargets.map(t=>t[0]).sort())
  for(const [name,path] of artistTargets){
    await page.goto(origin+'/artist')
    await page.locator('.pv-menu').getByRole('button',{name,exact:true}).click()
    await page.waitForURL(url=>url.pathname+url.search===path)
  }
  await page.goto(origin+'/artist')
  await page.locator('.pv-side-foot').getByRole('link',{name:/Label Control/}).click()
  await page.waitForURL('**/admin')
  // Shared shell across secondary pages and mobile navigation.
  await page.goto(origin+'/admin/settings')
  assert.equal(await page.locator('.pv-ai-launch').count(),0,'Do not present an unconnected assistant')
  await page.keyboard.press('Control+k')
  const finder=page.getByLabel('Find a workspace page')
  assert.ok(await finder.evaluate(el=>el===document.activeElement))
  await finder.fill('Artists')
  await visible(page.locator('.pv-search-results button').first())
  await page.keyboard.press('Escape')
  assert.equal(await finder.inputValue(),'')
  for(const width of [1440,1024,768,390,320]){
    await page.setViewportSize({width,height:900})
    assert.ok(await page.evaluate(()=>document.documentElement.scrollWidth<=innerWidth+1),'Settings overflow at '+width)
    if(width<768){
      await page.getByRole('button',{name:'Toggle workspace navigation'}).click()
      await page.locator('.pv-sidebar').waitFor({state:'visible'})
      await page.getByRole('button',{name:'Close workspace menu',exact:true}).click()
    }
  }
  await page.setViewportSize({width:1440,height:900})
  // Test owner integration settings links without sending real provider requests.
  await page.goto(origin+'/admin')
  await page.getByRole('link',{name:'Stripe payments',exact:true}).click()
  await page.getByRole('heading',{name:'Stripe payment settings'}).waitFor()
  await page.goto(origin+'/admin')
  await page.getByRole('link',{name:'SMTP email',exact:true}).click()
  await page.getByRole('heading',{name:'SMTP email settings'}).waitFor()
  await page.goto(origin+'/admin')
  await page.getByRole('link',{name:'Payment recovery',exact:true}).click()
  await page.getByRole('heading',{name:'Payment recovery',exact:true}).waitFor()
  // Crawl first-party guest GET links, including configured navigation and media cards.
  // No mutation endpoints or external services are invoked by this crawl.
  const crawlGuest=await browser.newContext({ignoreHTTPSErrors:true,viewport:{width:1440,height:900}})
  try{
    const gp=await crawlGuest.newPage()
    gp.on('pageerror',e=>errors.push(e.message))
    const visited=new Set(),todo=['/','/music','/artists','/videos','/beats','/store','/login','/register','/forgot-password']
    while(todo.length){
      const path=todo.shift()
      if(visited.has(path))continue
      assert.ok(visited.size<150,'Unexpected public navigation expansion')
      visited.add(path)
      const response=await gp.goto(origin+path)
      assert.ok(response&&response.status()<400,'Broken crawlGuest destination: '+path+' '+response?.status())
      await gp.locator('main').waitFor({state:'visible'})
      const links=await gp.locator('a[href]').evaluateAll(nodes=>nodes.map(a=>a.getAttribute('href')))
      for(const href of links){
        if(!href)continue
        const url=new URL(href,origin)
        if(url.origin!==origin)continue
        const next=url.pathname+url.search
        if(url.hash){
          // Home section anchors are verified on the home page below.
          if(url.pathname==='/')todo.push('/')
          continue
        }
        if(!visited.has(next)&&/^\/(?:$|artists(?:\/|$)|music(?:\/|$)|pages\/|videos(?:\/|$)|beats(?:\/|$)|store(?:\/|$)|login$|register$|forgot-password$)/.test(url.pathname))todo.push(next)
        else if(['/cart','/commerce','/account'].includes(url.pathname)){const rr=await crawlGuest.request.get(url.href,{maxRedirects:0});assert.equal(rr.status(),302,'Expected authentication redirect '+next)}
        else if(!visited.has(next)&&!/^\/(?:artists|music|pages|videos|beats|store|login|register|forgot-password|cart|commerce|account)(?:\/|$)/.test(url.pathname))throw Error('Unexpected first-party crawlGuest link: '+href)
      }
    }
    await gp.goto(origin)
    await gp.locator('main').waitFor({state:'visible'})
    for(const id of ['about','stream-pass','music','videos','store'])assert.equal(await gp.locator('#'+id).count(),1)
    console.log('PASS: public link crawl across '+visited.size+' unique guest pages and protected account redirects.')
  }finally{await crawlGuest.close()}
  console.log('PASS: 13 label sidebar routes, 2 dashboard tabs and 6 artist sidebar routes.')
  for (const width of [768,390,320]){
    await page.setViewportSize({width,height:900})
    await page.goto(origin+'/admin')
    await visible(page.getByRole('heading',{name:'Release & Campaign Studio',exact:true}))
    const fits=await page.evaluate(()=>document.documentElement.scrollWidth<=window.innerWidth+1)
    assert.ok(fits,'Horizontal overflow at '+width)
    if(width===390)await page.screenshot({path:evidence+'/dashboard-mobile.png'})
  }
  await page.setViewportSize({width:1440,height:900})
  await page.goto(origin+'/admin')
  await page.getByRole('button',{name:/Sign out/}).click()
  await page.waitForURL('**/login')
  await page.goto(origin+'/admin/settings')
  await page.waitForURL('**/login')
  assert.equal(errors.length,0,'Unhandled browser errors: '+errors.join('; '))
  console.log('PASS: actual HTTPS root ZIP install, setup lockout, logo, owner login, MFA, settings persistence, update access, logout, protected paths and responsive overflow.')
} finally {await browser.close()}
