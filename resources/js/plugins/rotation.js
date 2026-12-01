import {siteDestination} from './site-destination.js'
import {lockPageScroll} from './scroll-lock.js'
// Rotation does not use pixel IDs, campaign state or conversion cookies.
export function chooseCombination(set, history=[], random=Math.random) {
  const pick=a=>a[Math.floor(random()*a.length)]
  const shuffle=a=>{const b=[...a];for(let i=b.length-1;i>0;i--){const j=Math.floor(random()*(i+1));[b[i],b[j]]=[b[j],b[i]]}return b}
  if(set.mode==='fixed'){
    const priorLayout=history.at(-1)?.split(':')[0];const template=set.compositions.find(c=>c.layout===priorLayout)||pick(set.compositions)
    for(let i=0;i<10;i++){const offerIds=shuffle(set.offers).slice(0,set.count),id=[template.layout,...offerIds].join(':');if(!history.includes(id)||i===9)return {...template,id,offerIds}}
  }
  if(set.mode==='compositions') {
    const enabled=set.compositions.filter(c=>c.enabled!==false),available=enabled.filter(c=>!history.includes(c.id))
    return pick(available.length?available:enabled)
  }
  // Repeat shows in a visit keep the design and artwork; only the offer texts change (same as fixed popups).
  const prior=history.at(-1)?.split(':'),priorLayout=set.layouts.includes(prior?.[0])?prior[0]:null
  const priorArt=priorLayout&&prior.length===1+2*set.count?prior.slice(1+set.count):null,keptArt=priorArt?.every(a=>set.art.includes(a))?priorArt:null
  const backdrop={enabled:true,opacity:55,blur:6,blockClicks:true,...set.backdrop}
  for(let tries=0;tries<10;tries++){
    const layout=priorLayout||pick(set.layouts),offerIds=shuffle(set.offers).slice(0,set.count),artIds=offerIds.map((id,i)=>set.lockedArt?.[id]||keptArt?.[i]||pick(set.art))
    const id=[layout,...offerIds,...artIds].join(':')
    if(!history.includes(id)||tries===9)return {id,layout,offerIds,artIds,motion:true,backdrop}
  }
}
export function mountRotation(config) {
  if(navigator.webdriver||/bot\b|crawler|spider|headless/i.test(navigator.userAgent))return()=>{}
  if(typeof HTMLDialogElement==='undefined'||typeof HTMLDialogElement.prototype.showModal!=='function'||typeof IntersectionObserver==='undefined')return()=>{}
  const sets=config.rotation.sets.filter(s=>s.enabled)
  if(!sets.length)return()=>{}
  const controller=new AbortController(),{signal}=controller
  const storeKey='slim_rotation_visit_v1';let state
  try{state=JSON.parse(sessionStorage.getItem(storeKey))}catch{}
  if(!state||Date.now()-state.updated>30*60*1000)state={visit:crypto.randomUUID(),sets:{},updated:Date.now()}
  const persist=()=>{state.updated=Date.now();try{sessionStorage.setItem(storeKey,JSON.stringify(state))}catch{}}
  const base=new URL(config.baseUrl,location.href),hosts=new Set();let active=null,timer,disposed=false,last=-1000,pointer,start=performance.now(),initialScroll=scrollY;let destinationWarning=false;const evidence=new Set()
  const stats=s=>state.sets[s.id]||=( {shown:0,nextAt:0,history:[]} )
  const language=(navigator.languages||[navigator.language]).map(s=>s.toLowerCase().split('-')[0])[0]||'en'
  function eventPayload(type,card){return {event:type,eventId:crypto.randomUUID(),visit:state.visit,showId:active.showId,setId:active.set.id,compositionId:active.combination.id,layoutId:active.combination.layout,offerId:card?.offerId||'',artId:card?.artId||'',position:card?.position||0,language:card?.language||language,country:config.country||'',currency:card?.currency||config.currency||'USD',token:config.eventToken}}
  function send(type,card){if(!active)return;try{const body=JSON.stringify(eventPayload(type,card));Promise.resolve(fetch(new URL('event',base),{method:'POST',headers:{'Content-Type':'text/plain'},body,credentials:'omit',keepalive:true})).catch(()=>{})}catch{/* Telemetry must never prevent closing or the site's original CTA. */}}
  function close(){if(!active)return;if(active.displayed)send('close');const a=active;clearTimeout(a.readyTimer);active=null;const st=stats(a.set);st.nextAt=Date.now()+a.set.repeatDelay*1000;persist();a.observer?.disconnect();if(a.host.open)a.host.close();a.host.remove();a.plate?.remove();if(a.plate)hosts.delete(a.plate);hosts.delete(a.host);a.unlockScroll?.();if(a.displayed)a.previous?.focus?.({preventScroll:true});schedule()}
  function schedule(){clearTimeout(timer);if(disposed||(!active&&sets.every(s=>stats(s).shown>=s.maxShows)))return;timer=setTimeout(run,1000)}
  function run(){try{runSafely()}catch{dispose()}}
  function reveal(){
    if(!active||!active.contentReady||active.displayed||document.visibilityState!=='visible')return
    if(document.activeElement?.closest('input,textarea,select,[contenteditable="true"]')){schedule();return}
    const a=active;a.previous=document.activeElement
    a.host.style.removeProperty('display');a.host.style.removeProperty('visibility');a.host.style.removeProperty('pointer-events')
    if(a.format==='inline')a.host.setAttribute('open','');else if(a.modal)a.host.showModal();else{a.host.setAttribute('popover','manual');a.host.showPopover?.()}
    if(a.modal){const rect=a.host.getBoundingClientRect(),style=getComputedStyle(a.host);if(rect.width<100||rect.height<100||rect.right<=0||rect.bottom<=0||rect.left>=innerWidth||rect.top>=innerHeight||style.display==='none'||style.visibility==='hidden'||Number(style.opacity)===0){close();return}}
    if(a.format==='popup'&&!a.modal&&a.backdrop.enabled!==false){const plate=document.createElement('div');plate.setAttribute('popover','manual');plate.style.cssText=`position:fixed;inset:0;width:100vw;height:100dvh;max-width:none;max-height:none;margin:0;border:0;pointer-events:none;background:rgb(0 0 0 / ${(a.backdrop.opacity??55)/100});backdrop-filter:blur(${a.backdrop.blur??6}px)`;document.body.append(plate);plate.showPopover?.();a.host.hidePopover?.();a.host.showPopover?.();a.plate=plate;hosts.add(plate)}
    if(a.modal)a.unlockScroll=lockPageScroll()
    a.displayed=true;a.visible=true;a.frame.contentWindow?.postMessage({type:'slim-rotation-visibility',visible:true},base.origin)
  }
  function runSafely(){
    if(disposed||signal.aborted)return
    if(active){reveal();return}
    if(document.visibilityState!=='visible'||(config.rotation.behaviorRequired!==false&&evidence.size<2)){schedule();return}
    const eligible=sets.filter(s=>performance.now()-start>=s.delay*1000&&stats(s).shown<s.maxShows&&Date.now()>=stats(s).nextAt)
    if(!eligible.length){schedule();return}
    if(eligible.some(s=>s.destinationPolicy==='site')&&!siteDestination()){
      if(!destinationWarning){console.warn('[plugins] Popup waiting for an unambiguous site CTA');destinationWarning=true}
      schedule();return
    }
    // Fair round robin across eligible sets; no immediate repeat while another set is available.
    const candidates=eligible.filter(s=>s.id!==state.lastSet),set=(candidates.length?candidates:eligible)[0],st=stats(set)
    const combination=chooseCombination(set,st.history)
    if(!combination){schedule();return}
    const frame=document.createElement('iframe'),format=({'Sticky bar':'sticky','Floating card':'card','Inline':'inline','Inline selector':'inline','Banner':'inline','Poster':'inline'}[config.templateFormats?.[combination.layout]]||'popup')
    const backdrop=combination.backdrop||{},block=backdrop.blockClicks!==false,dim=backdrop.enabled!==false;const modal=format==='popup'&&block,host=document.createElement(modal?'dialog':'div')
    host.setAttribute('aria-label',set.name);host.dataset.slimRotation=set.id;host.style.cssText='padding:0;border:0;background:transparent;color:inherit;overflow:visible;max-width:none;max-height:none;z-index:2147483647;'

    const style=document.createElement('style');style.textContent=`dialog[data-slim-rotation]::backdrop{background:${dim?`rgb(0 0 0 / ${(backdrop.opacity??55)/100})`:'transparent'};backdrop-filter:blur(${dim?backdrop.blur??6:0}px)}`;host.append(style)
    frame.title=set.name;frame.style.cssText='display:block;border:0;width:100%;height:100%;background:transparent';frame.setAttribute('sandbox','allow-scripts allow-same-origin');frame.src=new URL('studio/runtime.html',base).href;host.append(frame)
    if(format==='sticky'){host.style.cssText+='position:fixed;inset:auto 0 12px;margin:0 auto;width:min(1100px,calc(100vw - 24px));height:min(440px,70dvh)'}
    else if(format==='card'){host.style.cssText+='position:fixed;inset:auto 12px 12px auto;margin:0;width:min(420px,calc(100vw - 24px));height:min(700px,calc(100dvh - 24px))'}
    else host.style.cssText+='position:fixed;inset:0;margin:auto;width:min(1140px,100vw);height:min(800px,100dvh)'
    const previous=document.activeElement
    if(format==='inline'){host.style.cssText='position:relative;display:block;border:0;padding:0;background:transparent;width:100%;height:700px;z-index:2147483647'}
    // Preload without entering the top layer, stealing focus or blocking the page.
    host.style.cssText+='display:block;visibility:hidden;pointer-events:none;'
    const container=format==='inline'?(document.querySelector('main article,article,main')||document.body):document.body
    container.append(host);hosts.add(host);active={host,frame,set,combination,format,modal,backdrop,showId:crypto.randomUUID(),previous,ready:false,contentReady:false,displayed:false}
    st.shown++;st.history.push(combination.id);st.history=st.history.slice(-100);state.lastSet=set.id;persist();
    active.readyTimer=setTimeout(()=>{if(active?.host===host&&!active.contentReady)close()},8000)
    host.addEventListener('cancel',e=>{e.preventDefault();close()},{signal})
    const begin=()=>{if(!active||active.host!==host||active.ready)return;active.ready=true;frame.contentWindow.postMessage({type:'slim-rotation-render',combination,amounts:set.amounts,country:config.country,currency:config.currency,visible:false,languages:navigator.languages||[navigator.language]},base.origin)}
    active.begin=begin
    // View events are gated by the placement's visibility in the host page as well as its card visibility.
    active.visible=false;active.observer=new IntersectionObserver(entries=>{if(active?.host===host){active.visible=active.displayed&&entries[0].isIntersecting&&entries[0].intersectionRatio>=.5;frame.contentWindow?.postMessage({type:'slim-rotation-visibility',visible:active.visible&&document.visibilityState==='visible'},base.origin)}},{threshold:[0,.5,1]});active.observer.observe(host)
  }
  document.addEventListener('keydown',e=>{if(e.key==='Escape'&&active)close()},{signal})
  window.addEventListener('message',e=>{
    if(!active||e.source!==active.frame.contentWindow||e.origin!==base.origin)return
    const m=e.data
    if(m?.type==='slim-rotation-ready'){active.begin();return}
    if(m?.type==='slim-rotation-close'||m?.type==='slim-rotation-error'){close();return}
    if(m?.type==='slim-rotation-rendered'){active.contentReady=true;clearTimeout(active.readyTimer);try{reveal()}catch{dispose()}return}
    if(!active.displayed)return
    if(!['slim-rotation-impression','slim-rotation-click'].includes(m?.type))return
    const c=m.card,index=Number(c?.position)-1
    if(!c||active.combination.offerIds[index]!==c.offerId||active.combination.artIds[index]!==c.artId)return
    if(m.type==='slim-rotation-impression'){if(active.visible&&document.visibilityState==='visible')send('impression',c)}
    else {
      if(active.set.destinationPolicy==='site'){
        const destination=siteDestination();if(!destination)return
        send('click',c)
        destination.element.click()
      }else {const payload=eventPayload('click',c),url=new URL('go',base);url.searchParams.set('data',JSON.stringify(payload));location.assign(url.href)}
    }
  },{signal})
  function track(e){if(!e.isTrusted||document.visibilityState!=='visible')return;let kind=e.type;if(kind==='pointermove'){if(!pointer){pointer=[e.clientX,e.clientY];return}if(Math.hypot(e.clientX-pointer[0],e.clientY-pointer[1])<30)return;kind='pointer'}if(kind==='pointerdown')kind='gesture';if(kind==='keydown'){if(e.repeat||['Shift','Control','Alt','Meta','Tab'].includes(e.key))return;kind='gesture'}if(kind==='scroll'&&Math.abs(scrollY-initialScroll)<50)return;const now=performance.now();if(now-last<500)return;last=now;evidence.add(kind);run()}
  for(const type of ['pointermove','pointerdown','keydown','scroll'])window.addEventListener(type,track,{signal,passive:true})
  document.addEventListener('visibilitychange',()=>{if(active)active.frame.contentWindow?.postMessage({type:'slim-rotation-visibility',visible:active.visible&&!document.hidden},base.origin);run()},{signal});schedule()
  function dispose(){disposed=true;controller.abort();clearTimeout(timer);clearTimeout(active?.readyTimer);active?.observer?.disconnect();for(const host of hosts){if(host.open)host.close();host.remove()}active?.unlockScroll?.();hosts.clear();active=null}
  return dispose
}
