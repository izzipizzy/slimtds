import assert from 'node:assert/strict'
import { chromium } from 'playwright'
import { readFile } from 'node:fs/promises'
const browser=await chromium.launch({executablePath:process.env.PLAYWRIGHT_CHROMIUM_EXECUTABLE_PATH||undefined})
try{
 const context=await browser.newContext({viewport:{width:390,height:844},isMobile:true,hasTouch:true})
 const page=await context.newPage(),errors=[];page.on('pageerror',e=>errors.push(e.message))
 await page.goto(process.env.OFFER_STUDIO_URL||'http://127.0.0.1:8767');await page.locator('#offer-count').waitFor()
 await page.selectOption('#language','ru');await page.selectOption('#country','CL');await page.selectOption('#offer-count','3')
 // Duplicate selection must replace another slot, rather than render the same promotion twice.
 await page.selectOption('#offer',await page.locator('#secondary-offer').inputValue())
 let f=page.frames()[1];await f.waitForSelector('.casino-card')
 const ids=await f.locator('.casino-card').evaluateAll(a=>a.map(e=>e.dataset.offerId));assert.equal(new Set(ids).size,3)
 await page.selectOption('#secondary-artwork','5');f=page.frames()[1];await f.waitForSelector('.casino-card')
 assert.equal(await f.locator('.casino-card').nth(1).getAttribute('data-art-id'),'source-6')
 await f.locator('.casino-card').nth(1).locator('.cta').tap()
 await page.waitForFunction(()=>document.querySelector('#preview-event').textContent.includes('position 2'))
 assert.match(await f.locator('.notice').textContent(),/Только превью/)
 const downloadPromise=page.waitForEvent('download');await page.locator('#export').tap();const download=await downloadPromise;const selection=JSON.parse(await readFile(await download.path(),'utf8'))
 assert.equal(selection.version,2);assert.equal(selection.language,'ru');assert.equal(selection.country,'CL');assert.equal(selection.currency,'CLP');assert.equal(selection.demoAmounts,true);assert.equal(selection.offers.length,3);assert.ok(selection.offers.every(o=>o.offer.category==='casino'));assert.equal(selection.offers[1].artwork.file,'assets/source-6.webp')
 // No hover on a touch context; idle motion must nevertheless be active when visible.
 await f.locator('.cta').first().scrollIntoViewIfNeeded()
 await f.waitForFunction(()=>document.querySelector('.cta').classList.contains('in-view'))
 assert.equal(await f.evaluate(()=>matchMedia('(hover:hover)').matches),false)
 assert.equal(await f.locator('.cta').first().evaluate(e=>getComputedStyle(e,'::after').animationName),'invitation')
 const time=await f.locator('.cta').first().evaluate(e=>e.getAnimations({subtree:true})[0].currentTime)
 await page.waitForTimeout(120)
 assert.ok(await f.locator('.cta').first().evaluate(e=>e.getAnimations({subtree:true})[0].currentTime)>time)
 await page.emulateMedia({reducedMotion:'reduce'})
 assert.equal(await f.locator('.cta').first().evaluate(e=>getComputedStyle(e,'::after').display),'none')
 await page.emulateMedia({reducedMotion:'no-preference'})
 await page.locator('#idle-motion').uncheck();f=page.frames()[1];await f.waitForSelector('.cta')
 assert.equal(await f.locator('.cta').first().evaluate(e=>getComputedStyle(e,'::after').animationName),'none')
 await f.locator('.close').tap();assert.equal(await f.locator('.replay').textContent(),'Показать снова');await f.locator('.replay').tap();await f.waitForSelector('.offer')
 await page.locator('[data-variant="6"]').tap();f=page.frames()[1];await f.waitForSelector('.gallery-nav');assert.match(await f.locator('.gallery-counter').textContent(),/\/ 3/)
 // Synthesize a finger swipe through Chromium, rather than relying on pointer-only scrolling.
 const grid=f.locator('.offer-grid');await grid.scrollIntoViewIfNeeded();const box=await grid.boundingBox();const y=box.y+Math.min(80,box.height/2);const cdp=await context.newCDPSession(page)
 await cdp.send('Input.dispatchTouchEvent',{type:'touchStart',touchPoints:[{x:box.x+box.width*.8,y}]})
 for(let i=1;i<=8;i++){await cdp.send('Input.dispatchTouchEvent',{type:'touchMove',touchPoints:[{x:box.x+box.width*(.8-i*.075),y}]});await page.waitForTimeout(20)}
 await cdp.send('Input.dispatchTouchEvent',{type:'touchEnd',touchPoints:[]});await page.waitForTimeout(300)
 assert.ok(await grid.evaluate(e=>Math.abs(e.scrollLeft))>20,'touch swipe should reveal another casino offer')
 assert.deepEqual(errors,[])
 console.log('PASS mobile: unique choices, independent images, click identity, export, hover-free idle motion, reduced motion, replay and touch swipe')
}finally{await browser.close()}
