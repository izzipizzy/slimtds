import assert from 'node:assert/strict'
import { chromium } from 'playwright'
import { mkdir, readFile, writeFile } from 'node:fs/promises'
import { eligibleOffers, resolveCurrency, formatAmount, uniqueSelection } from '../../resources/offer-studio/comparison.js'
const origin=process.env.OFFER_STUDIO_URL || 'http://127.0.0.1:8767'
const output=process.env.OFFER_STUDIO_OUTPUT || 'var/preview/offer-studio-comparison'
const data=JSON.parse(await readFile('resources/offer-studio/library.json','utf8')),pool=eligibleOffers(data)
assert.equal(new Set(uniqueSelection(pool,['offer-3','offer-3','offer-3'],3)).size,3)
assert.equal(resolveCurrency(data,'CL',pool).effective,'CLP')
assert.equal(resolveCurrency(data,'AR',pool).effective,'ARS')
assert.equal(resolveCurrency(data,'ZZ',pool).effective,'USD')
assert.equal(resolveCurrency(data,'CN',pool).effective,'USD')
assert.match(formatAmount(pool[0],'en','JPY'),/¥/)
const browser=await chromium.launch({executablePath:process.env.PLAYWRIGHT_CHROMIUM_EXECUTABLE_PATH || undefined})
await mkdir(output,{recursive:true})
const errors=[],failures=[];let checked=0
try {
 const page=await browser.newPage();page.on('pageerror',e=>errors.push(e.message))
 await page.goto(origin);await page.locator('#offer-count').waitFor()
 const viewports=process.env.OFFER_STUDIO_LOCALIZATION_ONLY?[]:[[320,568],[390,844],[768,1024],[1024,768],[1440,1000],[667,375]]
 for(const [width,height] of viewports) {
  await page.setViewportSize({width,height});await page.goto(origin);await page.locator('#offer-count').waitFor()
  for(const tab of ['copy','art','layouts']) { await page.locator(`[data-tab="${tab}"]`).click();if(await page.evaluate(()=>document.documentElement.scrollWidth>innerWidth+1))failures.push({width,tab,issue:'editor overflow'}) }
  await page.selectOption('#preview-width',width<=430?String(width):width<1000?'768':'1024')
  for(const count of ['2','3']) {
   await page.selectOption('#offer-count',count)
   for(const [lang,country] of [['en','DE'],['ru','AR'],['ar','CL']]) {
    await page.selectOption('#language',lang);await page.selectOption('#country',country)
    for(let variant=0;variant<12;variant++) {
     await page.locator(`[data-variant="${variant}"]`).click();const f=page.frames()[1];await f.waitForSelector('.casino-card');await f.waitForFunction(rev=>document.documentElement?.dataset.previewRevision===rev,await page.locator('#preview').getAttribute('data-revision'));await f.evaluate(()=>document.fonts.ready)
     const issues=await f.evaluate(({count,lang})=>{
      const issues=[],card=document.querySelector('.offer'),b=card.getBoundingClientRect(),items=[...card.querySelectorAll('.casino-card')]
      if(items.length!==Number(count))issues.push('wrong offer count')
      if(new Set(items.map(e=>e.dataset.offerId)).size!==items.length)issues.push('duplicate offers')
      if(items.some(e=>/sport|sportsbook/i.test(e.textContent)))issues.push('sports offer')
      if(document.documentElement.lang!==lang)issues.push('wrong language')
      if(document.documentElement.dir!==(lang==='ar'?'rtl':'ltr'))issues.push('wrong direction')
      if(document.documentElement.scrollWidth>innerWidth+1)issues.push('document overflow')
      if(b.top<0||b.bottom>innerHeight+1)issues.push('offer outside viewport')
      const close=card.querySelector('.close').getBoundingClientRect()
      if(close.top<0||close.bottom>innerHeight||close.left<0||close.right>innerWidth)issues.push('dismissal unreachable')
      for(const e of card.querySelectorAll('h1,h2,.bonus-value,strong,.extra,.cta span,.terms,.demo-note'))if(e.scrollWidth>e.clientWidth+2)issues.push('text overflow '+e.className+e.tagName)
      for(const item of items){const a=item.querySelector('.art').getBoundingClientRect();for(const e of item.querySelectorAll('h2,.bonus-value,.extra,.cta')){const r=e.getBoundingClientRect();if(a.width&&a.height&&Math.min(a.right,r.right)>Math.max(a.left,r.left)+2&&Math.min(a.bottom,r.bottom)>Math.max(a.top,r.top)+2)issues.push('image overlaps text')}const c=item.querySelector('.cta').getBoundingClientRect();if(Math.min(c.right,close.right)>Math.max(c.left,close.left)&&Math.min(c.bottom,close.bottom)>Math.max(c.top,close.top))issues.push('close overlaps CTA')}
      return issues
     },{count,lang})
     checked++;if(issues.length)failures.push({width,count,lang,country,variant,issues})
     if(count==='3'&&lang==='ru'&&[0,1,6,9].includes(variant))await page.locator('#preview').screenshot({path:`${output}/element-${width}-${variant}.png`})
    }
   }
  }
  await page.screenshot({path:`${output}/editor-${width}.png`,fullPage:true})
  const popup=page.waitForEvent('popup');await page.locator('#page-preview').click();const composed=await popup;await composed.setViewportSize({width,height});await composed.waitForSelector('.sticky');await composed.evaluate(()=>document.fonts.ready);await composed.waitForTimeout(80)
  const issues=await composed.evaluate(()=>{const issues=[],s=document.querySelector('.sticky').getBoundingClientRect(),c=document.querySelector('.compact'),b=c.getBoundingClientRect();if(getComputedStyle(c).position==='fixed'&&(b.top<0||b.bottom>s.top-8))issues.push('floating/sticky overlap');if(document.documentElement.scrollWidth>innerWidth+1)issues.push('composition overflow');return issues})
  if(issues.length)failures.push({width,compositionIssues:issues});await composed.screenshot({path:`${output}/composed-${width}.png`,fullPage:true});await composed.locator('.sticky .close').click();await composed.close()
  console.log(`Checked 72 casino combinations and composition at ${width}×${height}`)
 }
 await writeFile(`${output}/verification.json`,JSON.stringify({checked,errors,failures},null,2))
 // Exercise the country/language separation and each available translation.
 await page.selectOption('#offer-count','3');await page.locator('[data-variant="0"]').click()
 for(const lang of Object.keys(JSON.parse(await readFile('resources/offer-studio/locales.json','utf8')))){
  await page.selectOption('#language',lang);await page.selectOption('#country','JP');const f=page.frames()[1];await f.waitForSelector('.casino-card');await f.waitForFunction(rev=>document.documentElement?.dataset.previewRevision===rev,await page.locator('#preview').getAttribute('data-revision'));assert.equal(await f.locator('html').getAttribute('lang'),lang);const id=await f.locator('.casino-card').first().getAttribute('data-offer-id');const offer=pool.find(o=>o.id===id);const expected=await f.evaluate(({amount,lang})=>new Intl.NumberFormat(lang,{style:'currency',currency:'JPY',maximumFractionDigits:0}).format(amount),{amount:offer.previewAmounts.JPY,lang});assert.ok((await f.locator('.bonus-value').first().textContent()).includes(expected),lang+' JPY preview')
 }
 await page.selectOption('#language','ru')
 for(const country of ['DE','US','GB','CA','AU','BR','MX','AR','CL','IN','JP','KR','PL','TR','CH','SE','NO','UA','AE','NZ','CN','']){
  await page.selectOption('#country',country);const f=page.frames()[1];await f.waitForSelector('.casino-card');await f.waitForFunction(rev=>document.documentElement?.dataset.previewRevision===rev,await page.locator('#preview').getAttribute('data-revision'));assert.equal(await f.locator('html').getAttribute('lang'),'ru');const currency=resolveCurrency(data,country,pool).effective;const id=await f.locator('.casino-card').first().getAttribute('data-offer-id');const offer=pool.find(o=>o.id===id);assert.equal(await f.locator('html').getAttribute('data-currency'),currency);const expected=await f.evaluate(({amount,currency})=>new Intl.NumberFormat('ru',{style:'currency',currency,maximumFractionDigits:0}).format(amount),{amount:offer.previewAmounts[currency],currency});assert.ok((await f.locator('.bonus-value').first().textContent()).includes(expected),country+' regional amount');assert.equal(await f.locator('.demo-note').count(),currency==='EUR'?0:3)
 }
 await writeFile(`${output}/verification.json`,JSON.stringify({checked,errors,failures},null,2))
 assert.deepEqual(errors,[]);assert.deepEqual(failures,[],'See comparison verification report')
 console.log(`PASS ${checked} layouts, casino-only unique choices, translations, regional currencies and compositions`)
} finally {await browser.close()}
