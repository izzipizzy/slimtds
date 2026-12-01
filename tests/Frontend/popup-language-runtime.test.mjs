import assert from 'node:assert/strict'
import {readFileSync} from 'node:fs'
import {chromium} from 'playwright'

const base=process.env.PLUGIN_STUDIO_URL||'http://127.0.0.1:8768/plugins/studio/'
const catalog=JSON.parse(readFileSync('resources/offer-studio/locales.json'))
const browser=await chromium.launch({executablePath:process.env.PLAYWRIGHT_CHROMIUM_EXECUTABLE_PATH||undefined})
try{
  const page=await browser.newPage({viewport:{width:390,height:844}}),requests=[],errors=[]
  page.on('pageerror',e=>errors.push(e.message))
  page.on('request',r=>{if(new URL(r.url()).pathname.endsWith('/locales.json'))requests.push(r.url())})
  await page.route('https://fonts.googleapis.com/**',route=>route.abort())
  await page.addInitScript(()=>window.addEventListener('message',e=>{if(e.data?.type==='slim-rotation-ready')window.rendererReady=true;if(e.data?.type==='slim-rotation-click')window.lastCard=e.data.card}))
  async function render(){
    await page.goto(new URL('runtime.html',base).href)
    await page.waitForFunction(()=>window.rendererReady)
    await page.evaluate(()=>window.postMessage({type:'slim-rotation-render',combination:{layout:'split',offerIds:['offer-11','offer-13','offer-26'],artIds:['source-1','source-4','source-2']},amounts:{'offer-11':{USD:1000},'offer-13':{USD:5500}},currency:'USD',languages:['es-AR'],visible:true},location.origin))
    await page.locator('.casino-card').first().waitFor()
  }
  const localized=await page.request.get(new URL('locales.json?lang=es',base).href)
  assert.deepEqual(Object.keys(await localized.json()),['es'])
  assert.ok((await localized.body()).length<5000)
  const unknown=await page.request.get(new URL('locales.json?lang=zz',base).href)
  assert.deepEqual(Object.keys(await unknown.json()),['en'])
  await render()
  assert.equal(await page.locator('h1').textContent(),catalog.es.title)
  assert.equal(await page.locator('html').getAttribute('lang'),'es-AR')
  await page.evaluate(()=>document.querySelector('.cta').click())
  await page.waitForFunction(()=>window.lastCard)
  assert.equal(await page.evaluate(()=>window.lastCard.language),'es-ar','telemetry uses the normalized locale accepted by the event API')
  assert.equal(requests.length,1)
  assert.equal(new URL(requests[0]).searchParams.get('lang'),'es')
  await page.route('**/locales.json?lang=es',route=>route.abort())
  await render()
  assert.equal(await page.locator('h1').textContent(),catalog.en.title,'English remains available when the translation request fails')
  assert.equal(await page.locator('html').getAttribute('lang'),'en')
  assert.equal(await page.locator('.casino-card').count(),3)
  assert.equal(requests.length,2,'fallback is bundled, with no second request or full-catalog download')
  assert.deepEqual(errors,[])
  console.log('PASS one-language HTTP payload, unknown-language English fallback, regional browser locale, offline English fallback, no full-catalog request')
}finally{await browser.close()}
