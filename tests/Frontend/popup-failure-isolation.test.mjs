import assert from 'node:assert/strict'
import {createServer} from 'node:http'
import {readFileSync} from 'node:fs'
import {spawnSync} from 'node:child_process'
import {chromium} from 'playwright'

const upstream=process.env.PLUGIN_TEST_BASE_URL||'http://127.0.0.1:8768'
const rotation=JSON.parse(spawnSync('php',['-r',"require 'src/Plugin/FixedPopups.php';echo json_encode(App\\Plugin\\FixedPopups::rotation());"],{encoding:'utf8'}).stdout)
rotation.behaviorRequired=false
Object.assign(rotation.sets[0],{delay:1,maxShows:1})
const browser=await chromium.launch({executablePath:process.env.PLAYWRIGHT_CHROMIUM_EXECUTABLE_PATH||undefined})

async function fixture(mode){
  let impressions=0,enabled=true
  const server=createServer(async(req,res)=>{
    try{
      const url=new URL(req.url,'http://localhost')
      if(url.pathname==='/plugins.js'){res.setHeader('Content-Type','application/javascript');return res.end(readFileSync('public/plugins.js'))}
      if(url.pathname==='/plugins/config'){res.setHeader('Content-Type','application/json');return res.end(JSON.stringify({plugins:enabled?{conversion:{rotation,country:'ES',currency:'EUR'}}:{}}))}
      if(url.pathname==='/plugins/event'){let data='';for await(const chunk of req)data+=chunk;if(JSON.parse(data).event==='impression')impressions++;res.writeHead(204);return res.end()}
      if(url.pathname.startsWith('/plugins/studio/')){
        if(url.pathname.endsWith('/fonts.css')){res.setHeader('Content-Type','text/css');return res.end('')}
        if((mode==='images'&&url.pathname.includes('/assets/'))||(mode==='styles'&&url.pathname.endsWith('/preview.css'))||(mode==='catalog'&&url.pathname.endsWith('/library.json'))){res.writeHead(503);return res.end('Unavailable')}
        const response=await fetch(upstream+url.pathname+url.search)
        res.writeHead(response.status,{'Content-Type':response.headers.get('content-type')||'application/octet-stream'})
        return res.end(Buffer.from(await response.arrayBuffer()))
      }
      res.setHeader('Content-Type','text/html')
      res.end((mode==='hoststyles'?'<style>dialog{display:none!important}</style>':'')+'<main><input id="form" aria-label="Name"><button id="outside" onclick="this.dataset.clicks=Number(this.dataset.clicks||0)+1">Continue reading</button><a data-site-cta class="btn-primary" rel="sponsored" target="_blank" href="/play/test/?subid=a%2Fb" onclick="this.href+=\'&site_handler=kept\'">Existing site CTA</a><div style="height:2000px">Article</div></main><script src="/plugins.js"></script>')
    }catch{res.writeHead(503);res.end()}
  })
  await new Promise(resolve=>server.listen(0,'127.0.0.1',resolve))
  const context=await browser.newContext({viewport:{width:390,height:844},userAgent:'Mozilla/5.0 Chrome/146.0.0.0 Safari/537.36',reducedMotion:'reduce'})
  await context.addInitScript(()=>Object.defineProperty(navigator,'webdriver',{get:()=>false}))
  const page=await context.newPage(),errors=[]
  page.on('pageerror',e=>errors.push(e.message))
  return {page,context,errors,origin:'http://127.0.0.1:'+server.address().port,impressions:()=>impressions,disable:()=>{enabled=false},cleanup:async()=>{await context.close();await new Promise(resolve=>server.close(resolve))}}
}

try{
  await Promise.all(['images','styles','catalog','hoststyles'].map(async mode=>{
    const f=await fixture(mode)
    try{
      await f.page.goto(f.origin)
      await f.page.waitForFunction(()=>JSON.parse(sessionStorage.getItem('slim_rotation_visit_v1')||'null')?.sets?.['casino-fixed']?.shown===1)
      await f.page.waitForFunction(()=>!document.querySelector('[data-slim-rotation]'),{},{timeout:11000})
      assert.equal(await f.page.locator('dialog[open]').count(),0,mode+': failed content must never block the page')
      await f.page.locator('#outside').click()
      assert.equal(await f.page.locator('#outside').getAttribute('data-clicks'),'1')
      assert.equal(f.impressions(),0,mode+': no impression for an invisible popup')
      assert.deepEqual(f.errors,[])
    }finally{await f.cleanup()}
  }))
  const f=await fixture('healthy')
  try{
    await f.page.addInitScript(()=>{const original=window.fetch;window.fetch=(...args)=>{if(String(args[0]).endsWith('/plugins/event'))throw Error('Telemetry unavailable');return original(...args)}})
    await f.page.goto(f.origin)
    await f.page.locator('#form').fill('Visitor typing')
    await f.page.waitForFunction(()=>!!document.querySelector('[data-slim-rotation]'))
    await f.page.waitForTimeout(1500)
    assert.equal(await f.page.locator('dialog[open]').count(),0,'do not interrupt an active input')
    assert.equal(await f.page.locator('#form').evaluate(el=>el===document.activeElement),true)
    await f.page.locator('#outside').click()
    await f.page.locator('dialog[open]').waitFor()
    assert.equal(await f.page.evaluate(()=>document.body.style.position),'fixed','visible modal locks background scrolling')
    const popup=f.page.waitForEvent('popup')
    await f.page.frameLocator('[data-slim-rotation] iframe').locator('.cta').first().click()
    const destination=await popup
    await destination.waitForLoadState('domcontentloaded')
    assert.equal(new URL(destination.url()).search,'?subid=a%2Fb&site_handler=kept','telemetry errors cannot prevent the original site CTA or change GET')
    await f.page.frameLocator('[data-slim-rotation] iframe').locator('.close').click()
    await f.page.locator('dialog').waitFor({state:'detached'})
    assert.equal(await f.page.locator('dialog').count(),0)
    assert.equal(await f.page.evaluate(()=>document.body.style.position),'','closing restores body positioning')
    await f.page.locator('#outside').click()
    assert.equal(await f.page.locator('#outside').getAttribute('data-clicks'),'2')
    assert.deepEqual(f.errors,[])
  }finally{await f.cleanup()}
  const switched=await fixture('healthy')
  try{
    await switched.page.clock.install()
    await switched.page.goto(switched.origin)
    await switched.page.evaluate(()=>{document.documentElement.style.setProperty('overflow','auto','important');document.body.style.position='relative';document.body.style.paddingRight='7px';scrollTo(0,600)})
    const previousScroll=await switched.page.evaluate(()=>scrollY)
    await switched.page.locator('dialog[open]').waitFor({timeout:10000})
    assert.equal(await switched.page.evaluate(()=>document.body.style.position),'fixed')
    const backgroundTop=await switched.page.locator('#outside').evaluate(el=>el.getBoundingClientRect().top)
    await switched.page.mouse.move(3,3)
    await switched.page.mouse.wheel(0,500)
    assert.equal(await switched.page.locator('#outside').evaluate(el=>el.getBoundingClientRect().top),backgroundTop,'wheel on backdrop does not move the background')
    await switched.page.evaluate(()=>document.body.style.color='rgb(1, 2, 3)')
    switched.disable()
    await switched.page.clock.fastForward(31000)
    await switched.page.locator('dialog').waitFor({state:'detached'})
    assert.equal(await switched.page.evaluate(()=>scrollY),previousScroll,'global off restores original page position')
    assert.deepEqual(await switched.page.evaluate(()=>({position:document.body.style.position,padding:document.body.style.paddingRight,overflow:document.documentElement.style.overflow,priority:document.documentElement.style.getPropertyPriority('overflow'),color:document.body.style.color})),{position:'relative',padding:'7px',overflow:'auto',priority:'important',color:'rgb(1, 2, 3)'},'restore exact original scroll styles without undoing unrelated changes')
    await switched.page.clock.fastForward(90000)
    assert.equal(await switched.page.locator('[data-slim-rotation]').count(),0,'global off disposes the active popup and all future show timers')
    await switched.page.locator('#outside').click()
    assert.equal(await switched.page.locator('#outside').getAttribute('data-clicks'),'1')
    assert.deepEqual(switched.errors,[])
  }finally{await switched.cleanup()}
  console.log('PASS global off removes active popup and future timers; failed images/styles/catalog leave the site usable with zero impressions; active form preserved; telemetry failures preserve CTA, handlers, GET, new tab and closing')
}finally{await browser.close()}
