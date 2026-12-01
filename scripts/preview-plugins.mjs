// Run after the asset build: node scripts/preview-plugins.mjs
import { createServer } from 'node:http'
import { readFileSync, existsSync, appendFileSync } from 'node:fs'
import { spawnSync } from 'node:child_process'
import { dirname, resolve } from 'node:path'
import { fileURLToPath } from 'node:url'
const root = resolve(dirname(fileURLToPath(import.meta.url)), '..')
const port = Number(process.env.PLUGINS_PREVIEW_PORT || 8765)
const origin = `http://127.0.0.1:${port}`
const catalog = JSON.parse(readFileSync(resolve(root, 'resources/plugins/conversion-locales.json'), 'utf8'))
const countryCurrencies = JSON.parse(readFileSync(resolve(root, 'resources/plugins/country-currencies.json'), 'utf8')).countries
const fixedRotation=JSON.parse(spawnSync('php',['-r',"require 'src/Plugin/FixedPopups.php';echo json_encode(App\\Plugin\\FixedPopups::rotation());"],{encoding:'utf8'}).stdout)
let previewCountry = ''
let enabled = true
let config = { delay: 2, inlineCount: 3, formats: ['popup', 'sticky', 'card', 'inline'], locales: {
  ru: { title: 'Выберите предложение', cta: 'Выбрать', dismiss: 'Спасибо, не нужно', close: 'Закрыть', details: 'Демонстрация интерфейса. Это не действующий офер.', offers: [{ label: 'Казино · пример', value: '100% до {amount} + 200 FS', amounts: { USD: 500, EUR: 500, GBP: 400, CAD: 700, BRL: 2500, JPY: 75000, INR: 40000, PLN: 2000 }, url: `${origin}/offer` }, { label: 'Спорт · пример', value: '100% до {amount}', amounts: { USD: 200, EUR: 200, GBP: 160, CAD: 280, BRL: 1000, JPY: 30000, INR: 16000, PLN: 800 }, url: `${origin}/offer` }] },
  en: { title: 'Choose your bonus', cta: 'Choose offer', dismiss: 'No thanks', close: 'Close', details: 'Interface demo. This is not a live offer.', offers: [{ label: 'Casino · sample', value: '100% up to {amount} + 200 FS', amounts: { USD: 500, EUR: 500, GBP: 400, CAD: 700, BRL: 2500, JPY: 75000, INR: 40000, PLN: 2000 }, url: `${origin}/offer` }, { label: 'Sports · sample', value: '100% up to {amount}', amounts: { USD: 200, EUR: 200, GBP: 160, CAD: 280, BRL: 1000, JPY: 30000, INR: 16000, PLN: 800 }, url: `${origin}/offer` }] },
  fi: { title: 'Valitse bonuksesi', cta: 'Valitse', dismiss: 'Ei kiitos', close: 'Sulje', details: 'Käyttöliittymän esittely. Ei voimassa oleva tarjous.', offers: [{ label: 'Kasino · esimerkki', value: '100% jopa {amount} + 200 FS', amounts: { USD: 500, EUR: 500, GBP: 400, CAD: 700, BRL: 2500, JPY: 75000, INR: 40000, PLN: 2000 }, url: `${origin}/offer` }, { label: 'Urheilu · esimerkki', value: '100% jopa {amount}', amounts: { USD: 200, EUR: 200, GBP: 160, CAD: 280, BRL: 1000, JPY: 30000, INR: 16000, PLN: 800 }, url: `${origin}/offer` }] },
} }
for (const [lang, copy] of Object.entries(catalog.locales)) {
  if (!config.locales[lang]) config.locales[lang] = structuredClone(copy)
  for (const offer of config.locales[lang].offers) {
    offer.url = `${origin}/offer`
    if (!offer.amounts) {
      offer.value = '100% · {amount} + 200 FS'
      offer.amounts = { ...config.locales.en.offers[0].amounts }
    }
  }
}
const languageOptions = Object.entries(catalog.languages).map(([code, name]) => `<option value="${code}">${name}</option>`).join('')
const css = `*{box-sizing:border-box}body{margin:0;background:#f4f3ef;color:#2a2720;font:15px/1.6 Manrope,Arial,sans-serif}a{color:#923e12;text-underline-offset:3px}header{padding:16px 24px;border-bottom:1px solid #d4d0c7;background:#fafaf7;display:flex;flex-wrap:wrap;align-items:center;gap:20px}header strong{margin-right:auto}main{max-width:960px;margin:auto;padding:32px 24px}h1{font-size:32px;line-height:1.2;margin:0 0 16px}button,select{font:inherit;padding:9px 14px;border:1px solid #a8a399;border-radius:6px;background:#fafaf7;color:#2a2720;cursor:pointer}.notice{background:#fae4d3;padding:12px 16px;margin:0 0 24px;border-radius:6px}.stage{padding:24px;overflow:auto;min-height:85vh}iframe{display:block;border:1px solid #d4d0c7;background:#ede9e0;margin:auto;max-width:none}button:focus-visible,a:focus-visible,select:focus-visible{outline:3px solid #923e12;outline-offset:3px}`
const shell = (title, body, extra = '') => `<!doctype html><html lang="ru"><meta charset="utf-8"><meta name="viewport" content="width=device-width, initial-scale=1"><title>${title}</title><style>${css}</style>${extra}<header><strong>slimTDS / Plugins preview</strong><a href="/settings">Настройки плагина</a><a href="/">Элементы на странице</a></header>${body}</html>`
const server = createServer(async (req, res) => {
  try {
    const pathname = new URL(req.url, origin).pathname
    if (pathname === '/plugins.js' || pathname === '/plugins/conversion.js') {
      res.setHeader('Content-Type', 'application/javascript; charset=utf-8')
      return res.end(readFileSync(resolve(root, pathname === '/plugins.js' ? 'public/plugins.js' : 'resources/js/plugins/conversion.js')))
    }
    if(pathname==='/preview/global'&&req.method==='POST'){if(req.headers['x-preview-token']!=='local-preview'){res.writeHead(403);return res.end()}let body='';for await(const chunk of req)body+=chunk;enabled=JSON.parse(body).enabled===true;return res.end('{}')}
    if(pathname.startsWith('/plugins/studio/')){const upstream=await fetch('http://127.0.0.1:8767/'+pathname.slice('/plugins/studio/'.length)+new URL(req.url,origin).search);res.writeHead(upstream.status,{'Content-Type':upstream.headers.get('content-type')||'application/octet-stream'});return res.end(Buffer.from(await upstream.arrayBuffer()))}
    if(pathname==='/admin/offer-studio'){res.writeHead(302,{Location:'http://127.0.0.1:8767/?tab=rotation'});return res.end()}
    if(pathname==='/plugins/event'||pathname==='/plugins/go'){
      let data;if(pathname==='/plugins/event'){let body='';for await(const c of req)body+=c;data=JSON.parse(body)}else data=JSON.parse(new URL(req.url,origin).searchParams.get('data'));
      const rotations=fixedRotation;const set=rotations.sets.find(s=>s.id===data.setId&&s.enabled);if(!enabled||!set||data.token!=='preview'){res.writeHead(410);return res.end()}
      appendFileSync(resolve(root,'var/preview-conversion-events.jsonl'),JSON.stringify(data)+'\n');if(pathname==='/plugins/go'){res.writeHead(302,{Location:set.destinations[data.offerId]});return res.end()}res.writeHead(204,{'Access-Control-Allow-Origin':'*'});return res.end()
    }
    if (pathname === '/plugins/config') {
      res.setHeader('Content-Type', 'application/json'); res.setHeader('Cache-Control', 'no-store')
      const rotationFile=resolve(root,'var/preview-conversion-rotation.json');const rotation=fixedRotation;const templateFormats=Object.fromEntries(JSON.parse(readFileSync(resolve(root,'resources/offer-studio/templates.json'),'utf8')).map(t=>[t.id,t.format]));
      return res.end(JSON.stringify({ plugins: enabled ? { conversion: { ...config,...(rotation?{rotation,baseUrl:origin+'/plugins/',eventToken:'preview',templateFormats}:{}), country: previewCountry || null, currency: countryCurrencies[previewCountry] || 'USD' } } : {} }))
    }
    if (pathname.startsWith('/assets/')) {
      const filename = pathname.slice(8)
      if (!/^app\.[a-f0-9]+\.css$/.test(filename)) { res.statusCode = 404; return res.end() }
      res.setHeader('Content-Type', 'text/css'); return res.end(readFileSync(resolve(root, 'public/assets', filename)))
    }
    if (req.method === 'POST' && pathname === '/admin/settings') {
      let raw = ''
      for await (const chunk of req) { raw += chunk; if (raw.length > 100000) { res.statusCode = 413; return res.end() } }
      const data = new URLSearchParams(raw)
      enabled=data.has('plugin_conversion_enabled')&&!data.has('plugin_disable')
      res.writeHead(303, { Location: '/settings' }); return res.end()
    }
    res.setHeader('Content-Type', 'text/html; charset=utf-8')
    if (pathname === '/settings') {
      const manifest = JSON.parse(readFileSync(resolve(root, 'public/assets/manifest.json')))
      const rendered = spawnSync('php', [resolve(root, 'scripts/preview-plugins.php')], { input: JSON.stringify({ enabled, config }), encoding: 'utf8' })
      if (rendered.status !== 0) throw new Error(rendered.stderr)
      return res.end(shell('Настройки плагина · preview', `<main><div class="notice">Локальное превью настоящей формы настроек. Сохранение меняет только демо в памяти этого процесса; база и рабочие кампании не затрагиваются.</div>${rendered.stdout}</main>`, `<link rel="stylesheet" href="/assets/${manifest['app.css']}">`))
    }
    if (pathname === '/demo') {
      const selectedCountry = new URL(req.url, origin).searchParams.get('country') || ''
      previewCountry = /^[A-Z]{2}$/.test(selectedCountry) ? selectedCountry : ''
      return res.end(shell('Страница с оферами · preview', `<main><h1>Страница с конверсионными элементами</h1><div class="notice">Демо-оферы. Для настоящего поведенческого запуска нажмите кнопку, подождите секунду и прокрутите страницу. Задержка: ${config.delay} сек.</div><a href="/play/demo/?campaign=Ab3dE9&sub1=site%2Ftoken&button=main" rel="nofollow sponsored" target="_blank" class="btn-primary">Open existing site offer</a><button id="engage">Начать просмотр</button>${Array.from({length:16},(_,i)=>`<section><h2>Раздел ${i+1}</h2><p>Это пример содержательной страницы. Конверсионный плагин размещает предложения между разделами, показывает закреплённые действия и попап с выбором офера. Элементы используют выбранный язык посетителя и адаптируются к размеру окна.</p><p>Прокрутите ниже, чтобы оценить вставки в контент, их размеры и взаимодействие с плавающими элементами.</p></section>`).join('')}</main><script>sessionStorage.removeItem('slim_conversion_dismissed');sessionStorage.removeItem('slim_conversion_popup');const lang=new URLSearchParams(location.search).get('lang');if(${JSON.stringify(Object.keys(catalog.locales))}.includes(lang))Object.defineProperty(navigator,'languages',{get:()=>[lang]});</script><script defer src="/plugins.js" data-slim-plugins></script>`))
    }
    if(pathname==='/play/demo/'){const query=new URL(req.url,origin).search;res.writeHead(302,{Location:'/offer'+query});return res.end()}
    if (pathname === '/offer') return res.end(shell('Демо-офер', '<main><h1>Переход по оферу работает</h1><p>Это демонстрационный адрес. Замените ссылки и условия в настройках реальными.</p><a href="/">Вернуться в превью</a></main>'))
    return res.end(shell('Конверсионные элементы · preview', `<header><label>Экран <select id="size"><option value="1280,800">Desktop 1280 × 800</option><option value="768,1024">Tablet 768 × 1024</option><option value="390,844">Mobile 390 × 844</option><option value="320,568">Small 320 × 568</option><option value="667,375">Landscape 667 × 375</option></select></label><label>Язык <select id="lang">${languageOptions}</select></label><label>Страна <select id="country"><option value="">Неизвестна → USD</option><option value="US">US → USD</option><option value="FI">FI → EUR</option><option value="GB">GB → GBP</option><option value="CA">CA → CAD</option><option value="BR">BR → BRL</option><option value="JP">JP → JPY</option><option value="IN">IN → INR</option><option value="PL">PL → PLN</option></select></label><button id="reload">Начать заново</button></header><div class="stage"><iframe title="Демонстрация конверсионных элементов" id="frame" width="1280" height="800" src="/demo?lang=en"></iframe></div><script>const frame=document.getElementById('frame'),size=document.getElementById('size'),lang=document.getElementById('lang'),country=document.getElementById('country');function load(){const [w,h]=size.value.split(',');frame.width=w;frame.height=h;frame.src='/demo?lang='+lang.value+'&country='+country.value+'&v='+Date.now()}size.onchange=load;lang.onchange=load;country.onchange=load;document.getElementById('reload').onclick=load;</script>`))
  } catch (error) { res.statusCode = 500; res.end(String(error.message)) }
})
server.listen(port, '127.0.0.1', () => console.log(`Plugin preview: ${origin}/\nPlugin settings: ${origin}/settings`))
