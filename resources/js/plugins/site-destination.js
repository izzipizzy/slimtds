// Reuse the site's own CTA route. Do not rebuild affiliate URLs or merge GET parameters.
export function siteDestination(doc=document, base=location.href) {
  function candidate(a) {
    if(!a||a.closest('[data-slim-rotation]'))return null
    const raw=a.getAttribute('href')
    if(!raw||raw.startsWith('#'))return null
    try{const url=new URL(raw,base);if(!['https:','http:'].includes(url.protocol))return null
      return {url:url.href,target:a.getAttribute('target')||'_self',rel:a.getAttribute('rel')||'',element:a}
    }catch{return null}
  }
  const explicit=candidate(doc.querySelector('a[data-site-cta][href],a[data-offer-link][href],a[data-slim-destination][href]'))
  if(explicit)return explicit
  const campaign=configuredCampaign(doc,base)
  if(!campaign?.url)return null
  const element=doc.createElement('a')
  element.href=campaign.url;element.target='_blank';element.rel='sponsored noopener'
  return {url:element.href,target:element.target,rel:element.rel,element}
}

// Independent integrations can declare data-slim-campaign on their plugin script.
// Existing sites already declare c in their pixel; conflicting declarations fail closed.
export function configuredCampaign(doc=document, base=location.href) {
  const explicit=doc.querySelector('script[data-slim-plugins][data-slim-campaign]')?.getAttribute('data-slim-campaign')
  if(explicit!==null&&explicit!==undefined)return /^[a-zA-Z0-9_-]{1,128}$/.test(explicit)?{slug:explicit}:null
  const campaigns=new Map()
  for(const script of doc.querySelectorAll('script[src]')){
    try{
      const pixel=new URL(script.getAttribute('src'),base)
      if(!['http:','https:'].includes(pixel.protocol)||!pixel.pathname.endsWith('/p.js'))continue
      const values=pixel.searchParams.getAll('c')
      if(values.length!==1||!/^[a-zA-Z0-9_-]{1,128}$/.test(values[0]))return null
      const url=new URL(values[0],pixel)
      url.search=new URL(base).search
      campaigns.set(url.href,{slug:values[0],url:url.href})
    }catch{}
  }
  return campaigns.size===1?[...campaigns.values()][0]:null
}
