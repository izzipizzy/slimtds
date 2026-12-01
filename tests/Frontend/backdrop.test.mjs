import assert from 'node:assert/strict'
import { createServer } from 'node:http'
import { readFileSync } from 'node:fs'
import { chromium } from 'playwright'
const server = createServer((req, res) => {
  if (req.url === '/conversion.js') { res.setHeader('Content-Type', 'text/javascript'); return res.end(readFileSync('resources/js/plugins/conversion.js')) }
  res.end('<button id="background" style="position:fixed;left:10px;top:10px" onclick="window.clicks++">Background</button>')
})
await new Promise(resolve => server.listen(0, '127.0.0.1', resolve))
const browser = await chromium.launch({ executablePath: process.env.PLAYWRIGHT_CHROMIUM_EXECUTABLE_PATH || undefined })
try {
  for (const blockClicks of [true, false]) {
    const page = await browser.newPage({ userAgent: 'Mozilla/5.0 Chrome/140.0.0.0 Safari/537.36' })
    await page.addInitScript(() => {
      Object.defineProperty(navigator, 'webdriver', { get: () => false })
      const attach = Element.prototype.attachShadow
      Element.prototype.attachShadow = function (options) { const root = attach.call(this, options); window.testRoot = root; return root }
    })
    await page.goto(`http://127.0.0.1:${server.address().port}`)
    await page.evaluate(async blockClicks => {
      window.clicks = 0
      const { mountConversion } = await import('/conversion.js')
      mountConversion({ delay: 1, formats: ['popup'], backdrop: { enabled: true, opacity: 75, blur: 12, blockClicks }, locales: { en: { title: 'Offer', cta: 'Choose', dismiss: 'No thanks', close: 'Close', details: 'Terms', offers: [{ label: 'Welcome', value: 'Bonus', url: 'https://example.com' }] } } })
    }, blockClicks)
    await page.mouse.click(500, 400)
    await page.waitForTimeout(550)
    await page.mouse.move(100, 150)
    await page.mouse.move(250, 250)
    await page.waitForFunction(() => window.testRoot?.querySelector('dialog')?.open)
    const effects = await page.evaluate(() => {
      const root = window.testRoot, dialog = root.querySelector('dialog')
      const plate = root.querySelector('.popup-backdrop')
      const style = getComputedStyle(plate || dialog, plate ? undefined : '::backdrop')
      return { modal: dialog.matches(':modal'), blur: style.backdropFilter, color: style.backgroundColor }
    })
    assert.equal(effects.modal, blockClicks)
    assert.equal(effects.blur, 'blur(12px)')
    assert.equal(effects.color, 'rgba(0, 0, 0, 0.75)')
    await page.mouse.click(30, 20)
    assert.equal(await page.evaluate(() => window.clicks), blockClicks ? 0 : 1)
    await page.keyboard.press('Escape')
    await page.waitForFunction(() => !window.testRoot.querySelector('dialog').open && !window.testRoot.querySelector('.popup-backdrop'))
    assert.equal(await page.evaluate(() => !!window.testRoot.querySelector('.popup-backdrop')), false)
    await page.mouse.click(30, 20)
    assert.equal(await page.evaluate(() => window.clicks), blockClicks ? 1 : 2)
    console.log(`PASS backdrop: blur, dim, background ${blockClicks ? 'blocked' : 'clickable'}, Escape restores page`)
    await page.close()
  }
} finally { await browser.close(); await new Promise(resolve => server.close(resolve)) }
