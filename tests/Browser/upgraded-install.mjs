import assert from 'node:assert/strict'
import {readFileSync,unlinkSync} from 'node:fs'
import {chromium} from 'playwright'
const origin='https://localhost:8443'
const file='/tmp/polyversal-browser/upgrade-code'
const code=readFileSync(file,'utf8').trim()
unlinkSync(file)
const browser=await chromium.launch({headless:true})
try {
 const context=await browser.newContext({ignoreHTTPSErrors:true})
 const page=await context.newPage()
 await page.goto(origin+'/login')
 await page.getByLabel('Email address or username',{exact:true}).fill('browserowner')
 await page.getByLabel('Password',{exact:true}).fill('Testing-only-Web-Owner-12345')
 await page.getByRole('button',{name:/Sign in to Label Control/}).click()
 await page.waitForURL('**/security')
 await page.getByLabel('Authenticator or recovery code',{exact:true}).fill(code)
 await page.getByRole('button',{name:'Verify',exact:true}).click()
 await page.waitForURL('**/admin')
 await page.getByRole('heading',{name:'Release & Campaign Studio',exact:true}).waitFor()
 await page.goto(origin+'/admin/settings')
 await page.getByLabel('Site name',{exact:true}).waitFor()
 assert.equal(await page.getByLabel('Site name',{exact:true}).inputValue(),'Polyversal QA Preserved')
 assert.equal(await page.getByLabel('Timezone (IANA)',{exact:true}).inputValue(),'UTC')
 await page.goto(origin+'/admin/updates')
 await page.getByText('0.1.1',{exact:true}).waitFor()
 assert.equal((await context.request.get(origin+'/branding/logo')).status(),200)
 assert.equal((await context.request.get(origin+'/setup')).status(),404)
 assert.equal((await context.request.get(origin+'/data/media/qa.txt')).status(),404)
 await page.screenshot({path:'/tmp/polyversal-browser/evidence/upgrade-verified.png'})
 console.log('PASS: upgraded HTTPS application boots, preserved owner login/MFA, settings and logo, version updated and private access denied.')
} finally {await browser.close()}
