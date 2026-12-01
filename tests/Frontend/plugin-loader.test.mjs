import { readFileSync } from 'node:fs'
import vm from 'node:vm'
import assert from 'node:assert/strict'
import { selectLocale, formatOfferValue } from '../../resources/js/plugins/conversion.js'

assert.equal(selectLocale({ fi: {} }, ['de-DE']), null)
assert.equal(selectLocale({ en: {}, fi: {} }, ['de-DE'])[0], 'en')
assert.equal(selectLocale({ en: {} }, [])[0], 'en')
assert.equal(selectLocale({ en: {}, nb: {} }, ['no-NO'])[0], 'nb')
assert.equal(selectLocale({ en: {}, no: {} }, ['no-NO'])[0], 'no')
assert.equal(selectLocale({ en: {}, iw: {} }, ['iw'])[0], 'iw')
assert.equal(selectLocale({ en: {}, 'zh-tw': {}, zh: {} }, ['zh-Hant-HK'])[0], 'zh-tw')
const catalog = JSON.parse(readFileSync('resources/plugins/conversion-locales.json', 'utf8'))
assert.equal(Object.keys(catalog.locales).length, 77)
for (const lang of Object.keys(catalog.locales)) assert.equal(selectLocale(catalog.locales, [lang])[0], lang)
assert.equal(selectLocale({ fi: {} }, ['fi-FI'])[0], 'fi')
assert.equal(selectLocale({ 'pt-br': {}, pt: {} }, ['pt-BR'])[0], 'pt-br')
assert.equal(selectLocale({ ru: {}, en: {} }, ['fr', 'ru-RU', 'en'])[0], 'ru')
const offer = { value: '100% up to {amount}', amounts: { USD: 500, EUR: 450, GBP: 400, JPY: 75000 } }
assert.equal(formatOfferValue(offer, 'en', 'USD'), '100% up to $500')
assert.equal(formatOfferValue(offer, 'en', 'GBP'), '100% up to £400')
assert.match(formatOfferValue(offer, 'de', 'EUR'), /450.*€$/)
assert.match(formatOfferValue(offer, 'en', 'JPY'), /75,000/)
assert.equal(formatOfferValue(offer, 'en', 'CAD'), '100% up to $500')
assert.equal(formatOfferValue(offer, 'en'), '100% up to $500')
assert.equal(formatOfferValue({ value: 'No monetary amount' }, 'en', 'EUR'), 'No monetary amount')
let payload = { plugins: { conversion: { delay: 8 } } }, fail = false
let mounted = 0, disposed = 0, interval, visibility, liveConfig
const context = {
  URL, AbortController, setTimeout, clearTimeout,
  configuredCampaign:()=>({slug:"test-campaign"}),
  window: {},
  document: { currentScript: { src: 'https://tds.test/sub/plugins.js' }, readyState: 'complete', visibilityState: 'visible', addEventListener: (_, fn) => { visibility = fn } },
  mountConversion: config => { liveConfig = config; mounted++; return () => { disposed++ } },
  setInterval: (fn, delay) => { assert.equal(delay, 30000); interval = fn },
  fetch: async (url, options) => {
    assert.equal(url, 'https://tds.test/sub/plugins/config?c=test-campaign')
    assert.equal(options.credentials, 'omit')
    assert.equal(options.cache, 'no-store')
    if (fail) throw new Error('offline')
    return { ok: true, json: async () => payload }
  },
}
const source = readFileSync('resources/js/plugins.js', 'utf8').replace(/^import .*\n/gm, '')
vm.runInNewContext(source, context)
await new Promise(resolve => setImmediate(resolve))
assert.equal(mounted, 1)
await interval()
assert.equal(mounted, 1, 'unchanged configuration does not remount')
payload = { plugins: { conversion: { delay: 8, eventToken: 'hour-2', country: 'ES', currency: 'EUR' } } }
await interval()
assert.equal(mounted, 1, 'token and geo refresh preserve the active popup and behavior evidence')
assert.equal(disposed, 0)
assert.equal(liveConfig.eventToken, 'hour-2', 'telemetry uses the fresh token')
assert.equal(liveConfig.currency, 'EUR')
payload = { plugins: { conversion: { delay: 12 }, unknown: {} } }
await interval()
assert.equal(mounted, 2)
assert.equal(disposed, 1)
payload = { plugins: {} }
await interval()
assert.equal(disposed, 2, 'global off removes current UI')
payload = { plugins: { conversion: { delay: 12 } } }
await interval()
fail = true
await interval()
assert.equal(disposed, 3, 'network failures fail closed')
fail = false
context.document.visibilityState = 'hidden'
await interval()
assert.equal(mounted, 3, 'hidden page does not poll')
context.document.visibilityState = 'visible'
await visibility()
assert.equal(mounted, 4, 'foreground revalidates settings')
console.log('PASS loader: regional languages, preference order, independent URL, updates, global off, offline, visibility, unknown plugins')
