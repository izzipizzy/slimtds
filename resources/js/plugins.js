import { mountConversion } from './plugins/conversion.js'
import { configuredCampaign } from './plugins/site-destination.js'

// Explicit registry; conversion eligibility uses the site-declared campaign context.
const registry = { conversion: mountConversion }
const script = document.currentScript
if (!window.__slimPluginsLoaded && script?.src) {
  window.__slimPluginsLoaded = true
  const configUrl = new URL('plugins/config', script.src)
  const campaign = configuredCampaign()
  if (campaign) configUrl.searchParams.set('c', campaign.slug)
  const endpoint = configUrl.href
  const running = new Map()
  // Refresh telemetry credentials without resetting an open popup or behavior evidence.
  const signature = config => {
    if (!config) return undefined
    const { eventToken, country, currency, ...stable } = config
    return JSON.stringify(stable)
  }
  let busy = false
  async function refresh() {
    if (busy || document.visibilityState === 'hidden') return
    busy = true
    const controller = new AbortController()
    const timeout = setTimeout(() => controller.abort(), 8000)
    try {
      const response = await fetch(endpoint, { cache: 'no-store', credentials: 'omit', signal: controller.signal })
      if (!response.ok) throw new Error('Plugin configuration unavailable')
      const { plugins } = await response.json()
      if (!plugins || typeof plugins !== 'object' || Array.isArray(plugins)) throw new Error('Invalid plugins')
      for (const [id, current] of running) {
        if (signature(plugins[id]) !== current.signature) {
          current.dispose()
          running.delete(id)
        } else {
          for (const key of ['eventToken', 'country', 'currency']) current.config[key] = plugins[id][key]
        }
      }
      for (const [id, config] of Object.entries(plugins)) {
        if (!Object.hasOwn(registry, id) || running.has(id)) continue
        try {
          const liveConfig = {...config, baseUrl:new URL('plugins/', script.src).href}
          running.set(id, { signature: signature(config), config: liveConfig, dispose: registry[id](liveConfig) })
        } catch (_) { /* One plugin must not break the page or other plugins. */ }
      }
    } catch (_) {
      // Fail closed when the global switch cannot be verified.
      for (const current of running.values()) current.dispose()
      running.clear()
    } finally { clearTimeout(timeout); busy = false }
  }
  const start = () => {
    refresh()
    setInterval(refresh, 30000)
    document.addEventListener('visibilitychange', refresh)
  }
  if (document.readyState === 'loading') document.addEventListener('DOMContentLoaded', start, { once: true })
  else start()
}
