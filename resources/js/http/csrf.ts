// Laravel's XSRF cookie follows session regeneration. Read it at request time,
// not from a stale initial document after an Inertia login or MFA transition.
export function csrfHeaders():Record<string,string>{
  const cookie=document.cookie.split(';').map(s=>s.trim()).find(s=>s.startsWith('XSRF-TOKEN='))
  if(cookie){
    try{return {'X-XSRF-TOKEN':decodeURIComponent(cookie.slice('XSRF-TOKEN='.length))}}catch{}
  }
  const token=document.querySelector<HTMLMetaElement>('meta[name=csrf-token]')?.content
  return token?{'X-CSRF-TOKEN':token}:{}
}
