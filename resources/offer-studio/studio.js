import {resolveLanguage,languageNames} from './i18n.js'
import { eligibleOffers, resolveCurrency, formatAmount, uniqueSelection } from './comparison.js'
const [data, locales, css, templates, references] = await Promise.all([
  fetch('library.json',{cache:'no-store'}).then(r => r.json()), fetch('locales.json',{cache:'no-store'}).then(r => r.json()), fetch('preview.css?v=archive-3',{cache:'no-store'}).then(r => r.text()),
  fetch('templates.json',{cache:'no-store'}).then(r=>r.json()),fetch('references.json',{cache:'no-store'}).then(r=>r.json()),
])
const variants = templates.map(t=>[t.name,t.format,t.id])
const $ = s => document.querySelector(s)
const esc = s => String(s ?? '').replace(/[&<>"']/g, c => ({'&':'&amp;','<':'&lt;','>':'&gt;','"':'&quot;',"'":'&#39;'}[c]))
const pool = eligibleOffers(data)
let selected = 0, revision = 0, activeOffer = 0
const params = new URLSearchParams(location.search)
document.body.classList.toggle('embedded-studio',params.get('embedded')==='1')
const offerSelectors = ['#offer', '#secondary-offer', '#third-offer']
const artSelectors = ['#artwork', '#secondary-artwork', '#third-artwork']
for (const id of offerSelectors) $(id).innerHTML = pool.map(o => `<option value="${o.id}">${esc(o.amount)} · ${esc(o.extra || o.scope)}</option>`).join('')
for (const id of artSelectors) $(id).innerHTML = data.art.map((a,i) => `<option value="${i}">${esc(a.name)}</option>`).join('')
for (const [i,id] of ['offer-3','offer-2','offer-8'].entries()) $(offerSelectors[i]).value = id
for (const [i,id] of [0,3,1].entries()) $(artSelectors[i]).value = id
$('#language').innerHTML = Object.entries(languageNames(locales)).map(([id,name]) => `<option value="${id}">${name}</option>`).join('')
const regionNames = new Intl.DisplayNames(['en'], {type:'region'})
$('#country').innerHTML = '<option value="">Unknown → USD</option>' + Object.keys(data.countryCurrencies).sort((a,b) => regionNames.of(a).localeCompare(regionNames.of(b))).map(country => `<option value="${country}">${esc(regionNames.of(country))} · ${data.countryCurrencies[country]}</option>`).join('')
$('#country').value = 'DE'
const systemMotion=matchMedia('(prefers-reduced-motion: reduce)')
const showMotionPreference=()=>{if(!$('#motion-status'))return;$('#motion-status').textContent=systemMotion.matches?'Your system requests reduced motion. Button animation is disabled; interaction feedback remains.':'Idle light sweep and soft glow work without hover. Pauses offscreen and when the tab is hidden.'}
systemMotion.addEventListener('change',showMotionPreference);showMotionPreference()
$('#variants').innerHTML = variants.map((v,i) => `<button data-variant="${i}" class="${i === 0 ? 'active' : ''}">${v[0]}<span aria-hidden="true">→</span></button>`).join('')
function selections() {
  return offerSelectors.slice(0,+$('#offer-count').value).map((id,i) => ({offer:pool.find(o=>o.id===$(id).value),artwork:data.art[+$(artSelectors[i]).value],position:i+1}))
}
function reconcile(changed = 0) {
  const order = [changed,...[0,1,2].filter(i => i !== changed)]
  const ids = uniqueSelection(pool,order.map(i => $(offerSelectors[i]).value),3)
  order.forEach((slot,i) => { $(offerSelectors[slot]).value = ids[i] })
  $('#third-slot').hidden = $('#offer-count').value === '2'
  render()
}
function context() {
  const entries = selections(), language = $('#language').value
  return {entries,language,copy:locales[language] || locales.en,country:$('#country').value,...resolveCurrency(data,$('#country').value,entries.map(e=>e.offer))}
}
function scope(offer,copy) { if(offer.scopeKey&&copy.scopes?.[offer.scopeKey])return copy.scopes[offer.scopeKey];return offer.scope === 'First deposit' ? copy.first : /package/i.test(offer.scope) ? copy.package : copy.welcome }
function card(entry,index,ctx) {
  const {offer:o,artwork:a,position} = entry, t = ctx.copy
  const nonMoney=['spins','percentage'].includes(o.valueType),isDemo=!nonMoney&&o.verifiedAmounts?.[ctx.effective]!==o.previewAmounts?.[ctx.effective]
  const primary=formatAmount(o,ctx.language,ctx.effective)+(o.valueType==='spins'?' '+t.spins:'')
  const benefit = [o.freeSpins && o.valueType!=='spins' ? `${new Intl.NumberFormat(ctx.language).format(o.freeSpins)} ${t.spins}` : '',o.instantRound?t.instant:''].filter(Boolean).join(' + ')
  const artId = a.file.split('/').pop().split('.')[0]
  return `<section class="casino-card" data-offer-id="${o.id}" data-art-id="${artId}" data-position="${position}" style="--offer-position:${position}"><img class="art" src="${new URL(a.file,location.href)}" alt="${esc(a.name)}"><div class="card-copy"><h2>${esc(scope(o,t))}</h2><p class="bonus-value">${o.match?`<span class="match">${esc(o.match)}</span> `:''}<span class="up-to">${o.valueType==='percentage'?'':esc(t.upTo)}</span> <strong dir="auto">${esc(primary)}</strong></p>${benefit?`<p class="extra">+ ${esc(benefit)}</p>`:''}<button class="cta" type="button"><span>${esc(t.cta)}</span><svg aria-hidden="true" viewBox="0 0 24 24"><path d="M5 12h14m-5-5 5 5-5 5"/></svg></button>${isDemo?`<p class="demo-note">${esc(t.demo)}</p>`:''}</div></section>`
}
function component(index,ctx) {
  const v = variants[index], id = `comparison-title-${index}`
  return `<article class="offer ${v[2]}" data-layout-id="${v[2]}" aria-labelledby="${id}" style="--offer-count:${ctx.entries.length}"><button class="close" aria-label="${esc(ctx.copy.close)}">×</button><div class="offer-body"><div class="comparison-heading"><h1 id="${id}">${esc(ctx.copy.title)}</h1><p>${esc(ctx.copy.intro)}</p><p class="swipe-hint">${esc(ctx.copy.swipe.replace('{count}',ctx.entries.length))}</p></div><div class="gallery-nav" aria-label="${esc(ctx.copy.title)}"><button class="gallery-step" data-step="-1" aria-label="${esc(ctx.copy.previous)}"><svg viewBox="0 0 24 24" aria-hidden="true"><path d="m14 6-6 6 6 6"/></svg></button><div class="gallery-tabs">${ctx.entries.map((entry,i)=>`<button class="offer-tab" data-offer-index="${i}" aria-pressed="${i===activeOffer}" aria-label="${esc(ctx.copy.cta+' '+formatAmount(entry.offer,ctx.language,ctx.effective))}">${i+1}</button>`).join('')}</div><span class="gallery-counter" aria-live="polite">${activeOffer+1} / ${ctx.entries.length}</span><button class="gallery-step" data-step="1" aria-label="${esc(ctx.copy.next)}"><svg viewBox="0 0 24 24" aria-hidden="true"><path d="m10 6 6 6-6 6"/></svg></button></div><div class="offer-grid">${ctx.entries.map((entry,i)=>card(entry,i,ctx)).join('')}</div><p class="terms">${esc(ctx.copy.terms)} <span class="gallery-legal">${ctx.demo?esc(ctx.copy.demo)+'. ':''}</span></p></div></article>`
}
function documentFor(full = false) {
  const ctx = context(), modal = !full && ['Modal','Side drawer','Bottom sheet'].includes(variants[selected][1])
  const enabled = $('#dim').checked, darkness = enabled ? +$('#darkness').value / 100 : 0, blur = enabled ? +$('#blur').value : 0, block = $('#block').checked
  const metadata = {language:ctx.language,country:ctx.country,currency:ctx.effective}
  return `<!doctype html><html data-preview-revision="${full?'composed':frame.dataset.revision}" data-country="${esc(ctx.country)}" data-currency="${ctx.effective}" lang="${ctx.language}" dir="${resolveLanguage(locales,[ctx.language]).direction}"><meta name="viewport" content="width=device-width,initial-scale=1"><link rel="stylesheet" href="${new URL('fonts.css',location.href)}"><style>${css}.dimmer{background:rgb(0 0 0 / ${darkness});backdrop-filter:blur(${blur}px);-webkit-backdrop-filter:blur(${blur}px);pointer-events:${block?'auto':'none'}}</style><body class="${$('#idle-motion').checked?'motion-enabled':''}">${modal?`<div class="background-page" ${block?'inert':''}><h2>Discover something worth your time.</h2><p>Stories, guides and fresh perspectives. This page demonstrates the offer backdrop.</p><button onclick="this.textContent='Background click received'">Try clicking the page</button><div class="placeholder"></div></div><div class="dimmer"></div>`:''}<main class="${full?'composed':''}">${full?`<h1>A welcome worth exploring.</h1><p>Five placements. Two or three casino offers in each, with independent images and direct demo actions. ${ctx.demo?esc(ctx.copy.demo):''}</p>${[3,4,11,5,6].map(i=>component(i,ctx)).join('')}`:component(selected,ctx)}</main><div class="notice" role="status"></div><script>
const initialSlide=${activeOffer};const metadata=${JSON.stringify(metadata)};const copy=${JSON.stringify(ctx.copy)};
const composed=document.querySelector('.composed');
if(composed){const sticky=composed.querySelector('.sticky');const arrange=()=>composed.style.setProperty('--sticky-height',sticky?.isConnected?sticky.getBoundingClientRect().height+'px':'0px');const observer=new ResizeObserver(arrange);if(sticky)observer.observe(sticky);arrange();document.addEventListener('click',()=>requestAnimationFrame(arrange))}
for(const offer of document.querySelectorAll('.offer')){
const grid=offer.querySelector('.offer-grid'),cards=[...grid.children];let current=Math.min(initialSlide,cards.length-1),scrollTimer,scrollingTo=null;
const select=(index,move=true)=>{current=Math.max(0,Math.min(cards.length-1,index));offer.querySelectorAll('.offer-tab').forEach((tab,i)=>tab.setAttribute('aria-pressed',String(i===current)));offer.querySelector('.gallery-counter').textContent=(current+1)+' / '+cards.length;offer.querySelector('[data-step="-1"]').disabled=current===0;offer.querySelector('[data-step="1"]').disabled=current===cards.length-1;if(move&&offer.classList.contains('is-gallery')){scrollingTo={};const target=scrollingTo;cards[current].scrollIntoView({block:'nearest',inline:'start',behavior:matchMedia('(prefers-reduced-motion:reduce)').matches?'instant':'smooth'});setTimeout(()=>{if(scrollingTo===target)scrollingTo=null},800)};if(parent===self){const url=new URL(location.href);url.searchParams.set('slide',current);history.replaceState(null,'',url)}else parent.postMessage({type:'offer-studio-slide',index:current},'${location.origin}')};
const arrange=()=>{offer.classList.toggle('is-gallery',offer.clientWidth<620);select(current,false);if(offer.classList.contains('is-gallery')){grid.scrollLeft=cards[current].offsetLeft-cards[0].offsetLeft}};
new ResizeObserver(arrange).observe(offer);offer.addEventListener('click',event=>{const tab=event.target.closest('[data-offer-index]'),step=event.target.closest('[data-step]');if(tab)select(Number(tab.dataset.offerIndex));if(step)select(current+Number(step.dataset.step))});grid.addEventListener('scroll',()=>{clearTimeout(scrollTimer);scrollTimer=setTimeout(()=>{if(!offer.classList.contains('is-gallery')||scrollingTo!==null)return;const r=grid.getBoundingClientRect(),center=(r.left+r.right)/2;const nearest=cards.reduce((best,card,i)=>{const b=card.getBoundingClientRect();return Math.abs((b.left+b.right)/2-center)<best.distance?{index:i,distance:Math.abs((b.left+b.right)/2-center)}:best},{index:current,distance:Infinity});select(nearest.index,false)},100)},{passive:true});grid.addEventListener('scrollend',()=>{scrollingTo=null});grid.addEventListener('pointerdown',()=>{scrollingTo=null},{passive:true});arrange();
}
const reduced=matchMedia('(prefers-reduced-motion: reduce)');
const visibility=new IntersectionObserver(entries=>{for(const entry of entries)entry.target.classList.toggle('in-view',entry.isIntersecting&&entry.intersectionRatio>.5)},{threshold:[0,.5,1]});
for(const button of document.querySelectorAll('.cta'))visibility.observe(button);
const motionState=()=>document.body.classList.toggle('motion-paused',document.hidden||reduced.matches);document.addEventListener('visibilitychange',motionState);reduced.addEventListener('change',motionState);motionState();
let noticeTimer;
document.addEventListener('keydown',e=>{if(e.key==='Escape')document.querySelector('.close')?.click()});
document.addEventListener('click',e=>{
if(e.target.closest('.replay')){if(parent===self)location.reload();else parent.postMessage({type:'offer-studio-replay'},'${location.origin}')};
if(e.target.closest('.close')){e.target.closest('.offer').remove();document.querySelector('.dimmer')?.remove();document.querySelector('.background-page')?.removeAttribute('inert');if(!document.querySelector('.offer')){document.querySelector('main').innerHTML='<div class="empty"><p></p><button class="replay"></button></div>';document.querySelector('.empty p').textContent=copy.dismissed;document.querySelector('.replay').textContent=copy.replay}}
if(e.target.closest('.cta')||e.target.closest('.terms-button')){const card=e.target.closest('.casino-card'),n=document.querySelector('.notice');const payload={...metadata,layoutId:card.closest('.offer').dataset.layoutId,offerId:card.dataset.offerId,artworkId:card.dataset.artId,position:Number(card.dataset.position)};n.textContent=e.target.closest('.cta')?copy.preview+' · '+card.querySelector('.bonus-value').textContent.trim():copy.terms;clearTimeout(noticeTimer);n.style.display='block';noticeTimer=setTimeout(()=>n.style.display='none',5000);if(e.target.closest('.cta'))parent.postMessage({type:'offer-studio-click',selection:payload},'${location.origin}')}
});<\/script></body></html>`
}
let previewMode = matchMedia('(max-width:760px)').matches?'mobile':'desktop'
const frame=$('#preview'), stage=$('.stage')
function resizePreview() {
  const width=+$('#preview-width').value,height=+$('#preview-height').value,scale=Math.min(1,Math.max(1,stage.clientWidth-32)/width)
  frame.style.width=width+'px';frame.style.height=height+'px';frame.style.transform=`translateX(-50%) scale(${scale})`
  stage.style.height=Math.ceil(height*scale+32)+'px'
  $('#viewport-label').textContent=width+' × '+height+' · '+Math.round(scale*100)+'%'
  document.querySelectorAll('[data-size]').forEach(b=>b.setAttribute('aria-pressed',b.dataset.size===previewMode))
}
$('#preview-width').value=previewMode==='mobile'?'390':'1024'
$('#preview-width').onchange=()=>{previewMode=+$('#preview-width').value<=430?'mobile':'desktop';writeURL();resizePreview()}
$('#preview-height').onchange=()=>{writeURL();resizePreview()}
if(!['page','offer'].includes(params.get('view')))new ResizeObserver(resizePreview).observe(stage)
window.addEventListener('message',event=>{
  if(event.source!==frame.contentWindow||event.origin!==location.origin)return
  if(event.data?.type==='offer-studio-replay')render()
  if(event.data?.type==='offer-studio-slide'){activeOffer=Math.min(+$('#offer-count').value-1,Math.max(0,Number(event.data.index)||0));writeURL()}
  if(event.data?.type==='offer-studio-click')$('#preview-event').textContent=`Demo click: ${event.data.selection.offerId} · position ${event.data.selection.position} · ${event.data.selection.currency}`
})
function render() {
  activeOffer=Math.min(activeOffer,+$('#offer-count').value-1);writeURL()
  if(['page','offer'].includes(params.get('view'))){const html=documentFor(params.get('view')==='page');document.open();document.write(html);document.close();return}
  document.querySelectorAll('[data-variant]').forEach(b=>b.classList.toggle('active',+b.dataset.variant===selected))
  const ctx=context()
  $('#layout-name').textContent=variants[selected][0]
  const source=null

  $('#layout-type').textContent=`${variants[selected][1]} / ${ctx.entries.length} casino offers / ${ctx.language.toUpperCase()} / ${ctx.effective}`
  $('#currency-status').textContent=`${ctx.country||'Unknown'} → ${ctx.requested}${ctx.fallback?' → USD fallback':''}. ${ctx.demo?'Localization demo amounts; regional offers are not verified.':'Selected values match their captured currency or non-monetary benefit; eligibility requires verification.'}`
  $('#preview-event').textContent='Demo actions identify the template, offer, artwork and position.'
  frame.dataset.revision=String(++revision);frame.srcdoc=documentFor();resizePreview()
}
document.addEventListener('click',e=>{
  const v=e.target.closest('[data-variant]');if(v){selected=+v.dataset.variant;render()}
  const tab=e.target.closest('[data-tab]');if(tab){document.querySelectorAll('[data-tab]').forEach(b=>b.setAttribute('aria-selected',b===tab));for(const id of ['layouts','copy','art','references','rotation'])$('#'+id).hidden=id!==tab.dataset.tab;writeURL()}
  const size=e.target.closest('[data-size]');if(size){previewMode=size.dataset.size;$('#preview-width').value=previewMode==='mobile'?'390':'1024';$('#preview-height').value=previewMode==='mobile'?'780':'700';writeURL();resizePreview()}
})
for(const [slot,id]of offerSelectors.entries())$(id).onchange=()=>reconcile(slot)
for(const id of artSelectors)$(id).onchange=render
$('#offer-count').onchange=()=>reconcile()
for(const id of ['language','country'])$('#'+id).onchange=render
for(const id of ['dim','darkness','blur','block','idle-motion'])$('#'+id).oninput=()=>{$('#darkness-value').textContent=$('#darkness').value+'%';$('#blur-value').textContent=$('#blur').value+'px';render()}
$('#export').onclick=()=>{
  const ctx=context()
  const blob=new Blob([JSON.stringify({version:2,status:'design-reference',layout:{id:variants[selected][2],name:variants[selected][0]},language:ctx.language,country:ctx.country,currency:ctx.effective,requestedCurrency:ctx.requested,demoAmounts:ctx.demo,amountPolicy:data.previewAmountPolicy,backdrop:{enabled:$('#dim').checked,opacity:+$('#darkness').value,blur:+$('#blur').value,blockClicks:$('#block').checked},idleMotion:$('#idle-motion').checked,offers:ctx.entries.map(e=>({offer:Object.fromEntries(Object.entries(e.offer).filter(([key])=>!["url","host","original","lines","screenshot","captured"].includes(key))),artwork:{file:e.artwork.file,name:e.artwork.name,kind:e.artwork.kind},position:e.position,previewAmount:e.offer.previewAmounts?.[ctx.effective]??null,valueType:e.offer.valueType,previewValue:['spins','percentage'].includes(e.offer.valueType)?e.offer.numericValue:e.offer.previewAmounts[ctx.effective]}))},null,2)],{type:'application/json'})
  const a=document.createElement('a');a.href=URL.createObjectURL(blob);a.download='casino-comparison-selection.json';a.click();setTimeout(()=>URL.revokeObjectURL(a.href),1000)
}
$('#page-preview').onclick=()=>{const url=writeURL();url.searchParams.set('view','page');window.open(url.href,'_blank','noopener')}
$('#offer-list').innerHTML=data.offers.map(o=>`<article><div><b>${esc(o.scope)}</b></div><div><blockquote>${o.match?`<mark>${esc(o.match)}</mark>`:''} <mark>${esc(o.amount)}</mark>${o.extra?` + <mark>${esc(o.extra)}</mark>`:''}</blockquote><p>${esc(o.terms)}</p></div><div>${pool.some(p=>p.id===o.id)?`<button class="catalog-use" data-use-offer="${o.id}">Use as first offer</button>`:`<p>Currency needs configuration.</p>`}</div></article>`).join('')
$('#art-list').innerHTML=data.art.map((a,index)=>`<figure data-art-index="${index}"><img src="${a.file}" alt="${esc(a.name)}" loading="lazy"><figcaption>${esc(a.name)}</figcaption><p class="settings-note">${esc(a.kind)}</p><button class="catalog-use" data-use-art="${index}">Use this artwork</button></figure>`).join('')
function showTab(tab){document.querySelectorAll('[data-tab]').forEach(b=>b.setAttribute('aria-selected',b.dataset.tab===tab));for(const id of ['layouts','copy','art','references','rotation'])$('#'+id).hidden=id!==tab;writeURL()}
function applyTemplate(id){const i=templates.findIndex(t=>t.id===id);if(i<0)return;selected=i;const t=templates[i];if(t.offerIds){const ids=uniqueSelection(pool,t.offerIds,3);ids.forEach((id,i)=>$(offerSelectors[i]).value=id)}if(t.artIds)t.artIds.forEach((id,i)=>{const index=data.art.findIndex(a=>a.file.split('/').pop().split('.')[0]===id);if(index>=0)$(artSelectors[i]).value=index});activeOffer=0;showTab('layouts');reconcile()}
function filterCatalogs(){
const artQuery=$('#art-search').value.toLowerCase(),offerQuery=$('#offer-search').value.toLowerCase(),refQuery=$('#reference-search').value.toLowerCase();
$('#art-list').querySelectorAll('figure').forEach((el,i)=>el.hidden=!JSON.stringify(data.art[i]).toLowerCase().includes(artQuery));$('#offer-list').querySelectorAll('article').forEach((el,i)=>el.hidden=!JSON.stringify(data.offers[i]).toLowerCase().includes(offerQuery));$('#reference-list').querySelectorAll('article').forEach((el,i)=>el.hidden=!JSON.stringify(references.profiles[i]).toLowerCase().includes(refQuery));writeURL()
}
for(const id of ['art-search','offer-search','reference-search'])$('#'+id).oninput=filterCatalogs
$('#art-target').onchange=writeURL
$('#load-reference-set').onclick=()=>applyTemplate(templates[selected].id)
document.addEventListener('click',event=>{const art=event.target.closest('[data-use-art]'),offer=event.target.closest('[data-use-offer]'),reference=event.target.closest('[data-reference-template]');if(art){const target=+$('#art-target').value;$(artSelectors[target]).value=art.dataset.useArt;if(target===2)$('#offer-count').value='3';showTab('layouts');reconcile()}if(offer){$('#offer').value=offer.dataset.useOffer;activeOffer=0;showTab('layouts');reconcile()}if(reference)applyTemplate(reference.dataset.referenceTemplate)})
$('#layout-total').textContent=templates.length;$('#copy-total').textContent=data.offers.length;$('#art-total').textContent=data.art.length;$('#reference-total').textContent=references.siteCount;$('#library-total').textContent=`${templates.length} layouts · ${data.offers.length} offers · ${data.art.length} assets`

function writeURL(){
const url=new URL(location.href),q=url.searchParams;
document.body.classList.toggle('rotation-open',document.querySelector('[data-tab=rotation]')?.getAttribute('aria-selected')==='true');q.set('layout',variants[selected][2]);q.set('count',$('#offer-count').value);q.set('lang',$('#language').value);q.set('country',$('#country').value);q.set('offers',offerSelectors.map(id=>$(id).value).join(','));q.set('art',artSelectors.map(id=>data.art[+$(id).value].file.split('/').pop().split('.')[0]).join(','));q.set('width',$('#preview-width').value);q.set('height',$('#preview-height').value);q.set('slide',activeOffer);q.set('tab',document.querySelector('[data-tab][aria-selected="true"]').dataset.tab);
for(const[key,id]of [['art_q','art-search'],['refs_q','reference-search'],['offer_q','offer-search'],['art_target','art-target']])q.set(key,$('#'+id).value);for(const[key,id]of [['dim','dim'],['block','block'],['motion','idle-motion']])q.set(key,$('#'+id).checked?'1':'0');q.set('dark',$('#darkness').value);q.set('blur',$('#blur').value);history.replaceState(null,'',url);return url
}
function restoreURL(){
const select=(id,value)=>{if(value!==null&&[...$(id).options].some(o=>o.value===value))$(id).value=value};
selected=Math.max(0,variants.findIndex(v=>v[2]===params.get('layout')));select('#offer-count',params.get('count'));select('#language',params.get('lang'));select('#country',params.get('country'));if(params.has('country')&&!data.countryCurrencies[params.get('country')])$('#country').value='';select('#preview-width',params.get('width'));select('#preview-height',params.get('height'));previewMode=+$('#preview-width').value<=430?'mobile':'desktop';
for(const[i,value]of(params.get('offers')||'').split(',').entries())if(i<3)select(offerSelectors[i],value);
for(const[i,value]of(params.get('art')||'').split(',').entries())if(i<3){const index=data.art.findIndex(a=>a.file.split('/').pop().split('.')[0]===value);if(index>=0)$(artSelectors[i]).value=index}
for(const[key,id]of [['dim','dim'],['block','block'],['motion','idle-motion']])if(params.has(key))$('#'+id).checked=params.get(key)!=='0';
for(const[key,id,max]of [['dark','darkness',95],['blur','blur',24]])if(params.has(key)&&/^\d+$/.test(params.get(key)))$('#'+id).value=Math.min(max,Number(params.get(key)));
for(const[key,id]of [['art_q','art-search'],['refs_q','reference-search'],['offer_q','offer-search']])if(params.has(key))$('#'+id).value=params.get(key);select('#art-target',params.get('art_target'));
$('#darkness-value').textContent=$('#darkness').value+'%';$('#blur-value').textContent=$('#blur').value+'px';activeOffer=Math.max(0,Math.min(+$('#offer-count').value-1,Number(params.get('slide'))||0));
const tab=['layouts','copy','art','rotation'].includes(params.get('tab'))?params.get('tab'):'layouts';document.querySelectorAll('[data-tab]').forEach(b=>b.setAttribute('aria-selected',b.dataset.tab===tab));for(const id of ['layouts','copy','art','references','rotation'])$('#'+id).hidden=id!==tab;
}
restoreURL();reconcile();if(!['page','offer'].includes(params.get('view')))filterCatalogs()

if($('#save-composition'))$('#save-composition').onclick=()=>{const ctx=context();window.dispatchEvent(new CustomEvent('studio-save-composition',{detail:{layout:variants[selected][2],offerIds:ctx.entries.map(e=>e.offer.id),artIds:ctx.entries.map(e=>e.artwork.file.split('/').pop().split('.')[0]),backdrop:{enabled:$('#dim').checked,opacity:+$('#darkness').value,blur:+$('#blur').value,blockClicks:$('#block').checked},motion:$('#idle-motion').checked}}));showTab('rotation')}
