import assert from 'node:assert/strict'
import {createServer} from 'node:http'
import {readFileSync} from 'node:fs'
import {spawnSync} from 'node:child_process'
import {chromium} from 'playwright'

const rotation=JSON.parse(spawnSync('php',['-r',"require 'src/Plugin/FixedPopups.php';echo json_encode(App\\Plugin\\FixedPopups::rotation());"],{encoding:'utf8'}).stdout)
Object.assign(rotation.sets[0],{delay:1,repeatDelay:0,maxShows:1})
let behaviorRequired=true
const server=createServer((req,res)=>{
  if(req.url==='/plugins.js'){res.setHeader('Content-Type','application/javascript');return res.end(readFileSync('public/plugins.js'))}
  if(req.url==='/plugins/config'){res.setHeader('Content-Type','application/json');return res.end(JSON.stringify({plugins:{conversion:{rotation:{...rotation,behaviorRequired}}}}))}
  if(req.url==='/plugins/event'){res.writeHead(204);return res.end()}
  if(req.url.startsWith('/plugins/studio/')){res.writeHead(503);return res.end('Renderer unavailable')}
  res.setHeader('Content-Type','text/html');res.end('<main><button>Read</button><a data-site-cta class="btn-primary" rel="sponsored" href="/play/test/">Offer</a><div style="height:3000px">Content</div></main><script src="/plugins.js"></script>')
})
await new Promise(resolve=>server.listen(0,'127.0.0.1',resolve))
const browser=await chromium.launch({executablePath:process.env.PLAYWRIGHT_CHROMIUM_EXECUTABLE_PATH||undefined})
try{
  const context=await browser.newContext({userAgent:'Mozilla/5.0 Chrome/146.0.0.0 Safari/537.36'})
  await context.addInitScript(()=>Object.defineProperty(navigator,'webdriver',{get:()=>false}))
  const page=await context.newPage(),origin='http://127.0.0.1:'+server.address().port
  await page.goto(origin)
  await page.waitForTimeout(1500)
  assert.equal(await page.locator('dialog').count(),0,'default requires activity beyond the timer')
  await page.locator('button').click()
  await page.waitForTimeout(600)
  await page.mouse.wheel(0,400)
  await page.locator('dialog').waitFor({state:'attached'})
  assert.equal(await page.locator('dialog').evaluate(el=>el.open),false,'failed renderer never opens a modal or blocks the page')
  assert.equal(await page.evaluate(()=>JSON.parse(sessionStorage.slim_rotation_visit_v1).sets['casino-fixed'].shown),1,'failed iframe still consumes the show attempt')
  await page.waitForTimeout(10000)
  assert.equal(await page.locator('dialog').count(),0,'unavailable renderer cannot cause unlimited retries')
  behaviorRequired=false
  await page.evaluate(()=>sessionStorage.clear())
  await page.reload()
  await page.locator('dialog').waitFor({state:'attached',timeout:5000})
  assert.equal(await page.locator('dialog').evaluate(el=>el.open),false)
  const bot=await browser.newPage()
  await bot.goto(origin)
  await bot.waitForTimeout(2000)
  assert.equal(await bot.locator('dialog').count(),0,'turning off activity does not turn off bot exclusion')
  console.log('PASS behavior default gate, optional timer-only mode, persistent bot exclusion, renderer failure show limit')
}finally{await browser.close();await new Promise(resolve=>server.close(resolve))}
