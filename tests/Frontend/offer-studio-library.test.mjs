import assert from 'node:assert/strict'
import {chromium} from 'playwright'
import {readFile,mkdir,writeFile} from 'node:fs/promises'
import {eligibleOffers,resolveCurrency,formatAmount} from '../../resources/offer-studio/comparison.js'
const data=JSON.parse(await readFile('resources/offer-studio/library.json')),templates=JSON.parse(await readFile('resources/offer-studio/templates.json'))
assert.equal(new Set(data.art.map(a=>a.file)).size,data.art.length)
for(const o of data.offers){assert.equal(o.category,'casino');if(o.valueType==='money'&&o.currency)assert.equal(o.verifiedAmounts[o.currency],o.numericAmount)}
assert.equal(resolveCurrency(data,'AR',[data.offers.find(o=>o.id==='offer-7'),data.offers.find(o=>o.id==='offer-27')]).demo,false)
assert.equal(resolveCurrency(data,'DE',[data.offers.find(o=>o.id==='offer-27')]).demo,true)
assert.equal(formatAmount(data.offers.find(o=>o.id==='offer-24'),'en','ARS'),'2,000')
assert.equal(formatAmount(data.offers.find(o=>o.id==='offer-25'),'en','ARS'),'330%')
const b=await chromium.launch({executablePath:process.env.PLAYWRIGHT_CHROMIUM_EXECUTABLE_PATH||undefined}),errors=[],failures=[],out='var/preview/offer-studio-expansion'
await mkdir(out,{recursive:true})
try{
const page=await b.newPage({viewport:{width:1440,height:1100}});page.on('pageerror',e=>errors.push(e.message))
await page.goto('http://127.0.0.1:8767/?layout=rhino-board');await page.locator('#load-reference-set').click();await page.waitForFunction(()=>document.querySelector('#offer').value==='offer-20');assert.ok(page.url().includes('layout=rhino-board'))
assert.equal(await page.locator('[data-tab="references"],a[href*="8766"],#layout-reference[href]').count(),0)
await page.locator('[data-tab="art"]').click();await page.locator('#art-search').fill('White and gold');assert.equal(await page.locator('#art-list figure:visible').count(),1);await page.selectOption('#art-target','1');await page.locator('#art-list figure:visible [data-use-art]').click();const selected=await page.locator('#secondary-artwork').inputValue();assert.equal(data.art[Number(selected)].name,'White and gold gift')
for(const art of data.art){const r=await page.request.get('http://127.0.0.1:8767/'+art.file);assert.ok(r.ok(),art.file)}
await page.locator('[data-tab="copy"]').click();await page.locator('#offer-search').fill('offer-24');await page.locator('[data-use-offer="offer-24"]').click();let f=page.frames()[1];await f.waitForFunction(()=>document.querySelector('.casino-card')?.dataset.offerId==='offer-24');assert.match(await f.locator('.bonus-value').first().textContent(),/2,000 free spins/);assert.doesNotMatch(await f.locator('.bonus-value').first().textContent(),/€|ARS|\$/)
for(const t of templates.slice(12)){
 await page.selectOption('#preview-width','1280');await page.selectOption('#preview-height','780');await page.locator(`[data-variant="${templates.indexOf(t)}"]`).click();await page.locator('#load-reference-set').click();f=page.frames()[1];await f.waitForFunction(rev=>document.documentElement?.dataset.previewRevision===rev,await page.locator('#preview').getAttribute('data-revision'));await f.evaluate(()=>document.fonts.ready)
 const issues=await f.evaluate(()=>{const result=[];if(document.documentElement.scrollWidth>innerWidth+1)result.push('horizontal overflow');for(const e of document.querySelectorAll('h1,h2,.bonus-value,strong,.extra,.cta span'))if(e.scrollWidth>e.clientWidth+2)result.push('text overflow '+e.className);if(/NaN|undefined|Infinity/.test(document.querySelector('main').innerText))result.push('invalid value');return result})
 if(issues.length)failures.push({template:t.id,issues});await page.locator('#preview').screenshot({path:`${out}/desktop-${t.id}.png`})
}
await page.locator('[data-tab="art"]').click();await page.locator('#art-search').fill('');await page.screenshot({path:out+'/artwork-library.png',fullPage:true})
await writeFile(out+'/verification.json',JSON.stringify({templates:templates.length,offers:data.offers.length,art:data.art.length,errors,failures},null,2));assert.deepEqual(errors,[]);assert.deepEqual(failures,[]);console.log('PASS sample catalog, design presets, typedbonuses, searches, artwork selection and GET restore')
}finally{await b.close()}
