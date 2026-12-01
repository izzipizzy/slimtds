import assert from 'node:assert/strict'
import {chromium} from 'playwright'
import {mkdir,writeFile} from 'node:fs/promises'
const origin=process.env.OFFER_STUDIO_URL||'http://127.0.0.1:8767',output=process.env.OFFER_STUDIO_GALLERY_OUTPUT||'var/preview/offer-studio-gallery'
await mkdir(output,{recursive:true})
const browser=await chromium.launch({executablePath:process.env.PLAYWRIGHT_CHROMIUM_EXECUTABLE_PATH||undefined}),errors=[],failures=[]
let checked=0
try {
const page=await browser.newPage({viewport:{width:1440,height:1000}});page.on('pageerror',e=>errors.push(e.message))
for(const [width,height,lang]of [[320,568,'ru'],[390,780,'es'],[390,780,'ar'],[390,568,'de']]){
 await page.goto(`${origin}/?width=${width}&height=${height}&lang=${lang}&country=AR&count=3`);await page.locator('#preview-height').waitFor({state:'attached'})
 const layouts=process.env.OFFER_STUDIO_GALLERY_LAYOUTS?process.env.OFFER_STUDIO_GALLERY_LAYOUTS.split(',').map(Number):Array.from({length:await page.locator('[data-variant]').count()},(_,i)=>i)
 for(const layout of layouts){
  await page.locator(`[data-variant="${layout}"]`).click();const f=page.frames()[1];await f.waitForFunction(rev=>document.documentElement?.dataset.previewRevision===rev,await page.locator('#preview').getAttribute('data-revision'));await f.waitForSelector('.is-gallery');await f.evaluate(()=>document.fonts.ready)
  for(let index=0;index<3;index++){
   await f.locator('.offer-tab').nth(index).click();await f.waitForFunction(index=>{const g=document.querySelector('.offer-grid'),b=g.getBoundingClientRect(),card=g.children[index].getBoundingClientRect();return document.querySelector('.offer-tab[aria-pressed=true]').dataset.offerIndex===String(index)&&card.left>=b.left-2&&card.right<=b.right+2},index,{timeout:4000})
   const issues=await f.evaluate(index=>{
    const result=[],offer=document.querySelector('.offer'),grid=offer.querySelector('.offer-grid'),card=grid.children[index],g=grid.getBoundingClientRect(),c=card.querySelector('.cta').getBoundingClientRect(),image=card.querySelector('.art').getBoundingClientRect(),box=card.getBoundingClientRect();
    if(c.top<g.top-2||c.bottom>g.bottom+2||c.left<g.left-2||c.right>g.right+2)result.push('active CTA not fully visible');
    if(box.top<0||box.bottom>innerHeight)result.push('active card outside viewport');
    if(image.height<76||image.width<150)result.push('artwork too small');
    if(card.scrollHeight>card.clientHeight+2)result.push('card content overflows');
    if(offer.querySelector('.offer-tab[aria-pressed=true]').dataset.offerIndex!==String(index))result.push('wrong navigation selection');
    return result
   },index)
   checked++;if(issues.length)failures.push({width,height,lang,layout,index,issues})
   if(layout===0&&(index===0||index===2))await page.locator('#preview').screenshot({path:`${output}/final-${width}-${height}-${lang}-${index}.png`})
  }
 }
 console.log(`Checked ${layouts.length*3} fully visible mobile offers at ${width}×${height}, ${lang}`)
}
await writeFile(`${output}/verification.json`,JSON.stringify({checked,errors,failures},null,2))
// Every editor control must survive refresh, and the shared composition must have a real URL.
await page.goto(`${origin}/?layout=chest&count=2&lang=fr&country=CL&width=320&height=568&offers=offer-2,offer-1,offer-8&art=source-6,source-1,source-4&slide=1&tab=art&dim=0&block=0&motion=0&dark=75&blur=12`)
await page.locator('#preview-height').waitFor({state:'attached'});await page.reload();await page.waitForFunction(()=>document.querySelector('#language')?.value==='fr'&&document.querySelector('#offer-count')?.value==='2')
for(const [id,value]of [['#offer-count','2'],['#language','fr'],['#country','CL'],['#preview-width','320'],['#preview-height','568'],['#offer','offer-2'],['#secondary-offer','offer-1'],['#artwork','5'],['#darkness','75'],['#blur','12']])assert.equal(await page.locator(id).inputValue(),value,id)
assert.equal(await page.locator('[data-tab="art"]').getAttribute('aria-selected'),'true');for(const id of ['#dim','#block','#idle-motion'])assert.equal(await page.locator(id).isChecked(),false)
await page.locator('[data-tab="layouts"]').click();const popup=page.waitForEvent('popup');await page.locator('#page-preview').click();const composed=await popup;await composed.waitForSelector('.composed');assert.ok(composed.url().includes('view=page'));await composed.reload();await composed.waitForSelector('.composed');assert.equal(await composed.locator('.offer').count(),5);await composed.close()
await writeFile(`${output}/verification.json`,JSON.stringify({checked,errors,failures},null,2));assert.deepEqual(errors,[]);assert.deepEqual(failures,[])
console.log(`PASS ${checked} fully visible offers, large artwork, gallery navigation, GET restoration and composition refresh`)
}finally{await browser.close()}
