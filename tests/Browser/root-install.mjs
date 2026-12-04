import assert from 'node:assert/strict'
import { execFileSync } from 'node:child_process'
import { mkdirSync, writeFileSync } from 'node:fs'
import { createHmac } from 'node:crypto'
import { chromium } from 'playwright'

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
  // Never save the enrollment secret or recovery codes to screenshots or logs.
  await page.getByRole('link',{name:'Continue to workspace'}).click()
  await page.waitForURL('**/admin')
  await visible(page.getByRole('heading',{name:'Release & Campaign Studio',exact:true}))
  await page.screenshot({path:evidence+'/dashboard-desktop.png'})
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
