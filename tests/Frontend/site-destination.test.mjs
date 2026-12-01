import assert from 'node:assert/strict'
import {chromium} from 'playwright'
import {siteDestination,configuredCampaign} from '../../resources/js/plugins/site-destination.js'
const browser=await chromium.launch({executablePath:process.env.PLAYWRIGHT_CHROMIUM_EXECUTABLE_PATH||undefined})
try{
  const page=await browser.newPage()
  const base='https://lander.test/article/?subid=a%2Fb%2Bc&country=ES'
  const resolve=()=>page.evaluate(`(()=>{const d=(()=>{const configuredCampaign=${configuredCampaign.toString()};return ${siteDestination.toString()}})()(document,${JSON.stringify(base)});return d?{url:d.url,target:d.target}:null})()`)
  await page.setContent('<main><a class="btn-primary" href="/play/one/" rel="sponsored">One</a><a class="btn-primary" href="/play/two/" rel="sponsored">Two</a></main><script type="text/plain" src="/a/p.js?c=Ab3dE9&rec=0"></script>')
  assert.deepEqual(await resolve(),{url:'https://lander.test/a/Ab3dE9?subid=a%2Fb%2Bc&country=ES',target:'_blank'})
  await page.context().route('https://lander.test/a/Ab3dE9?**',r=>r.fulfill({contentType:'text/html',body:'Campaign endpoint'}))
  const popupPromise=page.context().waitForEvent('page')
  await page.evaluate(`(()=>{const configuredCampaign=${configuredCampaign.toString()};return ${siteDestination.toString()}})()(document,${JSON.stringify(base)}).element.click()`)
  const popup=await popupPromise
  await popup.waitForLoadState('domcontentloaded')
  assert.equal(popup.url(),'https://lander.test/a/Ab3dE9?subid=a%2Fb%2Bc&country=ES')
  await popup.close()
  await page.locator('script').evaluate(s=>s.src='https://tds.test/p.js?c=other')
  assert.equal((await resolve()).url,'https://tds.test/other?subid=a%2Fb%2Bc&country=ES')
  await page.locator('script').evaluate(s=>s.src='/a/p.js?c=../evil')
  assert.equal(await resolve(),null,'invalid campaign never becomes a path')
  await page.locator('script').evaluate(s=>s.remove())
  assert.equal(await resolve(),null,'comparison links never infer configuration')
  await page.setContent('<script type="text/plain" src="/a/p.js?c=one"></script><script type="text/plain" src="/a/p.js?c=two"></script>')
  assert.equal(await resolve(),null,'conflicting configured campaigns fail closed')
  await page.setContent('<a data-site-cta href="/custom/?exact=a%2Fb" target="_self">Configured CTA</a><script type="text/plain" src="/a/p.js?c=other"></script>')
  assert.deepEqual(await resolve(),{url:'https://lander.test/custom/?exact=a%2Fb',target:'_self'},'explicit independent plugin integration keeps its exact native CTA')
  console.log('PASS build-declared pixel campaign, first-party proxy, exact GET, explicit native CTA, no DOM guessing, conflicting configuration fail closed')
}finally{await browser.close()}
