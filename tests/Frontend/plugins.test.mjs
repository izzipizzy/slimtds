import assert from 'node:assert/strict'
import { createServer } from 'node:http'
import { readFileSync } from 'node:fs'
import { chromium } from 'playwright'
import { selectLocale } from '../../resources/js/plugins/conversion.js'

assert.equal(selectLocale({ fi: {} }, ['de-DE']), null)
assert.equal(selectLocale({ fi: { title: 'Finnish' } }, ['fi-FI'])[0], 'fi')
assert.equal(selectLocale({ 'pt-br': {}, pt: {} }, ['pt-BR'])[0], 'pt-br')
const locales = {
  en: { title: 'Choose your bonus', cta: 'Choose offer', dismiss: 'No thanks', close: 'Close', details: 'Offer terms apply. Read full terms before continuing.', offers: [{ label: 'Casino', value: '100% up to €500 + 200 FS', url: 'https://offer.test/casino' }, { label: 'Sports', value: '100% up to €200', url: 'https://offer.test/sport' }] },
  fi: { title: 'Valitse bonuksesi', cta: 'Valitse', dismiss: 'Ei kiitos', close: 'Sulje', details: 'Tarjouksen ehdot ovat voimassa.', offers: [{ label: 'Kasino', value: '100% jopa 500€ + 200 FS', url: 'https://offer.test/casino' }] },
}
let enabled = true
const config = { conversion: { delay: 1, inlineCount: 5, formats: ['popup', 'sticky', 'card', 'inline'], locales } }
const server = createServer((req, res) => {
  if (req.url === '/plugins.js') { res.setHeader('Content-Type', 'text/javascript'); return res.end(readFileSync('public/plugins.js')) }
  if (req.url === '/plugins/config') { res.setHeader('Content-Type', 'application/json'); return res.end(JSON.stringify({ plugins: enabled ? config : {} })) }
  res.setHeader('Content-Type', 'text/html; charset=utf-8')
  res.end(`<!doctype html><html><head><meta name="viewport" content="width=device-width, initial-scale=1"><style>body{margin:0;background:#ede9e0;font:18px Georgia;color:#302d29}main{max-width:760px;margin:auto;padding:24px}p{line-height:1.7;margin:40px 0}.hostile{position:fixed;inset:0;z-index:2147483647;pointer-events:none}</style></head><body><main><h1>Independent content page</h1>${Array.from({length:22},(_,i)=>`<p>Section ${i+1}. Useful content remains readable. Visitors can compare the offers and continue browsing without a campaign or a tracking pixel. This page intentionally includes a hostile high z-index layer.</p>`).join('')}</main><div class="hostile"></div><script defer src="/plugins.js" data-slim-plugins></script></body></html>`)
})
await new Promise(resolve => server.listen(0, '127.0.0.1', resolve))
const url = `http://127.0.0.1:${server.address().port}`
const browser = await chromium.launch({ headless: true, executablePath: process.env.PLAYWRIGHT_CHROMIUM_EXECUTABLE_PATH || undefined })
const userAgent = 'Mozilla/5.0 (Macintosh; Intel Mac OS X 10_15_7) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/140.0.0.0 Safari/537.36'
const screenshots = '/private/tmp/slimtds-conversion'
async function prepare(context, human = true) {
  await context.addInitScript(({ human }) => {
    if (human) Object.defineProperty(navigator, 'webdriver', { get: () => false })
    window.testRoots = []
    window.testConversionGateReady = false
    const addListener = window.addEventListener.bind(window)
    window.addEventListener = function(type, listener, options) {
      if (type === 'pointerdown') window.testConversionGateReady = true
      return addListener(type, listener, options)
    }
    const original = Element.prototype.attachShadow
    Element.prototype.attachShadow = function (options) {
      const root = original.call(this, options)
      window.testRoots.push(root)
      return root
    }
  }, { human })
}
async function interact(page) {
  await page.waitForFunction(() => window.testConversionGateReady)
  await page.mouse.click(50, 80)
  await page.waitForTimeout(550)
  await page.mouse.wheel(0, 260)
  await page.waitForFunction(() => window.testRoots.some(root => root.querySelector('dialog[open]')))
}
try {
  for (const [name, viewport] of Object.entries(process.env.PLUGINS_TEST_FOCUS === 'locales' ? {} : { desktop: { width: 1440, height: 1000 }, tablet: { width: 768, height: 1024 }, mobile: { width: 390, height: 844 }, narrow: { width: 320, height: 568 }, landscape: { width: 667, height: 375 } })) {
    const context = await browser.newContext({ viewport, locale: 'fi-FI', reducedMotion: 'reduce', userAgent })
    await prepare(context)
    const page = await context.newPage()
    const errors = []
    page.on('pageerror', error => errors.push(error.message))
    await page.goto(url)
    await page.waitForTimeout(1100)
    assert.equal(await page.locator('[data-slim-conversion]').count(), 0, `${name}: idle visitors see nothing`)
    await interact(page)
    assert.equal(await page.locator('[data-slim-conversion]').count(), 5)
    const geometry = await page.evaluate(() => {
      const root = window.testRoots[0], dialog = root.querySelector('dialog'), box = dialog.getBoundingClientRect()
      return { text: dialog.textContent, left: box.left, right: box.right, top: box.top, bottom: box.bottom, overflow: document.documentElement.scrollWidth > innerWidth, topLayer: root.host.matches(':popover-open'), inline: window.testRoots.slice(1).map(root => root.querySelector('a').href) }
    })
    assert.match(geometry.text, /Valitse bonuksesi/)
    assert.equal(geometry.overflow, false, `${name}: no horizontal overflow`)
    assert.ok(geometry.left >= 0 && geometry.right <= viewport.width && geometry.top >= 0 && geometry.bottom <= viewport.height, `${name}: popup fits viewport`)
    assert.ok(geometry.topLayer, `${name}: top layer`)
    assert.ok(geometry.inline.every(link => link === 'https://offer.test/casino'))
    await page.screenshot({ path: `${screenshots}-${name}.png` })
    await page.keyboard.press('Escape')
    assert.equal(await page.evaluate(() => window.testRoots[0].querySelector('dialog').open), false)
    await page.screenshot({ path: `${screenshots}-${name}-closed.png` })
    assert.equal(errors.length, 0, errors.join('\n'))
    if (name === 'desktop') {
      await page.clock.install()
      enabled = false
      await page.clock.fastForward(31000)
      await page.waitForFunction(() => !document.querySelector('[popover]') && !document.querySelector('[data-slim-conversion]'))
      enabled = true
    }
    await context.close()
    console.log(`PASS ${name}: trusted behavior, delay, Finnish, 5 placements, top layer, layout, Escape`)
  }
  for (const [label, locale, human] of [['English fallback', 'de-DE', true], ['webdriver', 'en-US', false]]) {
    const context = await browser.newContext({ locale, userAgent })
    await prepare(context, human)
    const page = await context.newPage()
    await page.goto(url)
    if (human) {
      await page.waitForTimeout(1100)
      await interact(page)
      assert.match(await page.evaluate(() => window.testRoots[0].querySelector('dialog').textContent), /Choose your bonus/)
      assert.equal(await page.evaluate(() => window.testRoots[0].host.lang), 'en')
    } else {
      await page.mouse.click(50, 80)
      await page.waitForTimeout(550)
      await page.mouse.wheel(0, 260)
      await page.waitForTimeout(1100)
      assert.equal(await page.locator('[data-slim-conversion], [popover]').count(), 0)
    }
    await context.close()
    console.log(`PASS ${label}`)
  }
  const currencyOffer = { value: '100% up to {amount}', amounts: { USD: 500, EUR: 450, GBP: 400, JPY: 75000 }, label: 'Offer', url: 'https://offer.test/currency' }
  const catalog = JSON.parse(readFileSync('resources/plugins/conversion-locales.json', 'utf8'))
  Object.assign(locales, catalog.locales)
  locales.en.offers = [currencyOffer]
  config.conversion.currency = 'GBP'
  for (const locale of ['es-MX', 'fr-FR', 'de-DE', 'ar-SA', 'hi-IN', 'ja-JP']) {
    const context = await browser.newContext({ locale, userAgent, viewport: { width: 320, height: 568 } })
    await prepare(context)
    const page = await context.newPage()
    await page.goto(url)
    await interact(page)
    const lang = locale.split('-')[0]
    const state = await page.evaluate(() => {
      const root = window.testRoots[0], dialog = root.querySelector('dialog')
      return { lang: root.host.lang, dir: root.host.dir, title: dialog.querySelector('h2').textContent,
        overflow: document.documentElement.scrollWidth > innerWidth,
        stickyVisibility: getComputedStyle(root.querySelector('.sticky')).visibility }
    })
    assert.equal(state.lang, lang)
    assert.equal(state.title, catalog.locales[lang].title)
    assert.equal(state.dir, lang === 'ar' ? 'rtl' : 'ltr')
    assert.equal(state.overflow, false)
    assert.equal(state.stickyVisibility, 'hidden', 'floating UI waits for popup dismissal')
    if (lang === 'ar') await page.screenshot({ path: `${screenshots}-arabic.png` })
    await page.keyboard.press('Escape')
    await page.waitForFunction(() => getComputedStyle(window.testRoots[0].querySelector('.sticky')).visibility === 'visible')
    await context.close()
    console.log(`PASS ${locale}: translated popup, direction, narrow viewport, floating conflict rule`)
  }
  for (const [currency, expected] of [['GBP', '£400'], ['EUR', '€450'], ['CAD', '$500']]) {
    config.conversion.currency = currency
    const context = await browser.newContext({ locale: 'en-US', userAgent })
    await prepare(context)
    const page = await context.newPage()
    await page.goto(url)
    await interact(page)
    assert.ok((await page.evaluate(() => window.testRoots[0].querySelector('dialog .value').textContent)).includes(expected))
    await context.close()
    console.log(`PASS currency ${currency}: ${expected}`)
  }
} finally { await browser.close(); await new Promise(resolve => server.close(resolve)) }
