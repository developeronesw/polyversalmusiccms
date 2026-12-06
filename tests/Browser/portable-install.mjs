import assert from 'node:assert/strict'
import {execFileSync} from 'node:child_process'
import {chromium} from 'playwright'
const origin='https://localhost:8445'
const root='/srv/polyversal/hosted-ci'
const password='Testing-only-Hosted-Owner-12345'
const browser=await chromium.launch({headless:true})
try {
  const context=await browser.newContext({ignoreHTTPSErrors:true})
  const page=await context.newPage()
  await page.goto(origin)
  await page.waitForURL('**/setup')
  await page.getByRole('heading',{name:'Welcome to your label.'}).waitFor()
  const fill=(label,value)=>page.getByLabel(label,{exact:true}).fill(value)
  const key=execFileSync('sudo',['cat',root+'/data/setup-key.txt'],{encoding:'utf8'}).trim()
  assert.match(key,/^[a-f0-9]{64}$/)
  for(const [label,value] of Object.entries({'One-time setup key':key,'Site name':'Hosted QA','HTTPS domain':origin,'Empty database name':'polyversal_hosted_ci','Database username':'pvhosteddb','Database password':'ci-hosted-disposable-password','Name':'Hosted QA Owner','Username':'hostedowner','Email':'hosted@example.test','Password (14+ characters)':password,'Confirm password':password})) await fill(label,value)
  await page.getByRole('button',{name:'Initialize Polyversal Music CMS'}).click()
  await page.waitForURL('**/login',{timeout:60000})
  assert.equal((await context.request.get(origin+'/setup')).status(),404)
  for(const path of ['/.env','/data/.env','/data/installation.enc','/vendor/autoload.php','/storage/logs/laravel.log','/bin/first-visit.php']) {
    assert.equal((await context.request.get(origin+path,{maxRedirects:0})).status(),404,path)
  }
  await fill('Email address or username','hostedowner')
  await fill('Password',password)
  await page.getByRole('button',{name:/Sign in to Label Control/}).click()
  await page.waitForURL('**/security')
  await page.getByRole('heading',{name:'Set up your authenticator'}).waitFor()
  console.log('PASS: alternate root browser setup, private HTTP denial and owner MFA requirement.')
} finally {await browser.close()}
