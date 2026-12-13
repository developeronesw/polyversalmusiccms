import assert from 'node:assert/strict'
import {readFileSync,unlinkSync} from 'node:fs'
import {createHmac,createHash} from 'node:crypto'
import {chromium} from 'playwright'
assert.equal(process.env.GITHUB_ACTIONS,'true')
const origin='https://localhost:8443'
const ownerPass='Testing-only-Web-Owner-12345',artistPass='Testing-only-browser-listener-123'
const keyFile='/tmp/polyversal-browser/legal-code'
const recovery=readFileSync(keyFile,'utf8').trim();unlinkSync(keyFile)
const browser=await chromium.launch({headless:true})
const owner=await browser.newContext({ignoreHTTPSErrors:true,acceptDownloads:true})
const fan=await browser.newContext({ignoreHTTPSErrors:true,acceptDownloads:true})
const op=await owner.newPage(),ap=await fan.newPage()
function totp(secret){
  const chars='ABCDEFGHIJKLMNOPQRSTUVWXYZ234567'
  const bits=[...secret].map(c=>chars.indexOf(c).toString(2).padStart(5,'0')).join('')
  const key=Buffer.from(bits.match(/.{8}/g).map(s=>parseInt(s,2)))
  const counter=Buffer.alloc(8);counter.writeBigUInt64BE(BigInt(Math.floor(Date.now()/30000)))
  const hash=createHmac('sha1',key).update(counter).digest()
  return String((hash.readUInt32BE(hash[19]&15)&0x7fffffff)%1000000).padStart(6,'0')
}
async function login(page,user,pass){
  await page.goto(origin+'/login')
  await page.getByLabel('Email address or username',{exact:true}).fill(user)
  await page.getByLabel('Password',{exact:true}).fill(pass)
  await page.getByRole('button',{name:/Sign in to Label Control/}).click()
}
function pdf(text){
  // Valid, inert one-page PDF, no active content or personal data.
  const stream='BT /F1 12 Tf 40 100 Td ('+text+') Tj ET\n'
  const objects=['<< /Type /Catalog /Pages 2 0 R >>','<< /Type /Pages /Kids [3 0 R] /Count 1 >>','<< /Type /Page /Parent 2 0 R /MediaBox [0 0 300 150] /Resources << /Font << /F1 4 0 R >> >> /Contents 5 0 R >>','<< /Type /Font /Subtype /Type1 /BaseFont /Helvetica >>','<< /Length '+Buffer.byteLength(stream)+' >>\nstream\n'+stream+'endstream']
  let out='%PDF-1.4\n';const offsets=[0]
  for(let i=0;i<objects.length;i++){offsets.push(Buffer.byteLength(out));out+=(i+1)+' 0 obj\n'+objects[i]+'\nendobj\n'}
  const xref=Buffer.byteLength(out)
  out+='xref\n0 '+offsets.length+'\n0000000000 65535 f \n'
  for(const offset of offsets.slice(1))out+=String(offset).padStart(10,'0')+' 00000 n \n'
  out+='trailer\n<< /Size '+offsets.length+' /Root 1 0 R >>\nstartxref\n'+xref+'\n%%EOF\n'
  return Buffer.from(out)
}
async function upload(page,kind,bytes,pass,expected){
  const form=page.locator('form').filter({has:page.getByRole('heading',{name:'Upload legal document'})})
  await form.getByLabel('Document type').selectOption(kind)
  await form.getByLabel('PDF or ID image').setInputFiles({name:kind+'.pdf',mimeType:'application/pdf',buffer:bytes})
  await form.getByLabel('Confirm password',{exact:true}).fill(pass)
  const submitted=page.waitForResponse(r=>r.request().method()==='POST'&&new URL(r.url()).pathname.endsWith('/documents'))
  await form.getByRole('button',{name:'Encrypt and store'}).click()
  const response=await submitted
  console.log('Legal synthetic upload HTTP status:',response.status())
  try{
    await page.getByText(expected,{exact:true}).waitFor()
  }catch(e){
    // Synthetic fixtures only. Report validation paragraphs, not passwords or document contents.
    console.error('Legal upload result missing:',await form.locator('p').allTextContents())
    console.error('Legal upload destination:',new URL(page.url()).pathname)
    throw e
  }
}
try{
  await login(op,'browserowner',ownerPass)
  await op.waitForURL('**/security')
  await op.getByLabel('Authenticator or recovery code').fill(recovery)
  await op.getByRole('button',{name:'Verify',exact:true}).click()
  await op.waitForURL('**/admin')
  await op.goto(origin+'/admin/catalog?view=artists')
  await op.getByLabel('Artist name',{exact:true}).fill('Synthetic Legal Artist')
  await op.getByLabel('Genre',{exact:true}).fill('R&B')
  await op.getByLabel('Artist type',{exact:true}).selectOption('human')
  await op.getByRole('button',{name:'Save profile',exact:true}).click()
  await op.getByText('Artist profile saved.').waitFor()
  await op.goto(origin+'/admin/legal')
  await op.getByRole('heading',{name:'Artist signing & Legal Docs'}).waitFor()
  await op.getByLabel('Artist',{exact:true}).selectOption({label:'Synthetic Legal Artist · human'})
  await op.getByLabel('Verified listener',{exact:true}).selectOption({label:'browserlistener'})
  await op.getByLabel('Confirm password',{exact:true}).fill(ownerPass)
  const issued=op.waitForResponse(r=>r.request().method()==='POST'&&new URL(r.url()).pathname==='/admin/legal/invite')
  await op.getByRole('button',{name:'Issue 72-hour invite'}).click()
  assert.equal((await issued).status(),201,'Legal invitation must be created by the actual protected endpoint')
  const tokenField=op.getByLabel('Private invitation code',{exact:true})
  await tokenField.waitFor()
  const token=await tokenField.inputValue();assert.match(token,/^[a-f0-9]{64}$/)
  await op.getByRole('link',{name:/Synthetic Legal Artist · human · invited/}).waitFor()
  const casePath=await op.getByRole('link',{name:/Synthetic Legal Artist · human · invited/}).getAttribute('href')
  assert.match(casePath,/^\/admin\/legal\/\d+$/)
  const applicantPath=casePath.replace('/admin/','/onboarding/')
  await op.getByRole('button',{name:'Clear code'}).click()
  await login(ap,'browserlistener',artistPass)
  await ap.waitForURL('**/account')
  await ap.goto(origin+'/onboarding')
  await ap.getByLabel('Private invitation code').fill(token)
  await ap.getByRole('button',{name:'Claim invitation'}).click()
  await ap.waitForURL('**/security')
  const secret=(await ap.locator('form code').innerText()).trim()
  await ap.getByLabel('Confirm account password').fill(artistPass)
  await ap.getByLabel('Authenticator code').fill(totp(secret))
  await ap.getByRole('button',{name:'Verify',exact:true}).click()
  await ap.getByRole('heading',{name:'Access verified'}).waitFor()
  const artistRecovery=(await ap.locator('section code').allTextContents())[0].trim()
  await ap.getByRole('link',{name:'Continue to workspace'}).click()
  await ap.waitForURL('**/onboarding')
  await op.goto(origin+casePath)
  const contract=pdf('Synthetic QA contract - not a real agreement')
  await upload(op,'contract',pdf('POLYVERSAL_QA_SYNTHETIC_SIGNATURE_20261205'),ownerPass,'Document scanning did not succeed. Upload rejected; contact the label.')
  await upload(op,'contract',contract,ownerPass,'Document encrypted and stored privately.')
  await ap.goto(origin+applicantPath)
  await ap.getByRole('heading',{name:'Synthetic Legal Artist · Legal Docs'}).waitFor()
  await ap.getByLabel('Confirm password to download').fill(artistPass)
  const downloaded=ap.waitForEvent('download')
  await ap.getByRole('button',{name:'Download',exact:true}).click()
  const file=await downloaded
  const downloadedBytes=readFileSync(await file.path())
  assert.equal(createHash('sha256').update(downloadedBytes).digest('hex'),createHash('sha256').update(contract).digest('hex'))
  await upload(ap,'id',pdf('Synthetic QA ID - no personal information'),artistPass,'Document encrypted and stored privately.')
  await upload(ap,'w9',pdf('Synthetic QA tax fixture - no tax information'),artistPass,'Document encrypted and stored privately.')
  const acceptance=ap.locator('form').filter({has:ap.getByRole('heading',{name:'Electronic contract acceptance'})})
  await acceptance.getByLabel('Typed legal name').fill('Synthetic QA Artist')
  await acceptance.getByLabel('I reviewed this exact document and consent to electronic acceptance.').check()
  await acceptance.getByLabel('Confirm password',{exact:true}).fill(artistPass)
  await acceptance.getByRole('button',{name:'Record acceptance'}).click()
  await ap.getByText('Electronic acceptance recorded for the exact contract version.',{exact:true}).waitFor()
  // Direct admin access is denied to an MFA-enrolled applicant.
  assert.equal((await fan.request.get(origin+'/admin/legal',{maxRedirects:0})).status(),403)
  await op.reload()
  const review=op.locator('form').filter({has:op.getByRole('heading',{name:'Owner review'})})
  await review.getByLabel(/I manually reviewed/).check()
  await review.getByLabel('Confirm password',{exact:true}).fill(ownerPass)
  await review.getByRole('button',{name:'Approve case'}).click()
  await op.getByText('Case approved. Artist access requires MFA.',{exact:true}).waitFor()
  await ap.goto(origin+'/artist')
  await ap.waitForURL('**/security')
  await ap.getByLabel('Authenticator or recovery code').fill(artistRecovery)
  await ap.getByRole('button',{name:'Verify',exact:true}).click()
  await ap.waitForURL('**/artist')
  await ap.goto(origin+'/artist/catalog?view=artists')
  await ap.getByRole('heading',{name:'Catalog management'}).waitFor()
  assert.equal(await ap.getByRole('button',{name:/Browser QA Artist/}).count(),0)
  await ap.getByRole('button',{name:/Synthetic Legal Artist/}).waitFor()
  assert.equal((await fan.request.get(origin+'/admin/legal',{maxRedirects:0})).status(),403)
  console.log('PASS: real browser invitation, applicant MFA, scanner-rejected PDF, encrypted contract download integrity, ID/W9 upload, exact-contract acceptance, owner approval, fresh artist MFA and scoped catalog.')
}finally{await browser.close()}
