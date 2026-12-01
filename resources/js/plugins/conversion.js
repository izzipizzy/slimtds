import {mountRotation} from './rotation.js'
export function selectLocale(locales, languages) {
  for (const language of languages) {
    let tag = String(language).toLowerCase().replaceAll('_', '-')
    if (locales[tag]) return [tag, locales[tag]]
    const originalBase = tag.split('-')[0]
    tag = tag.replace(/^iw(?=-|$)/, 'he').replace(/^in(?=-|$)/, 'id').replace(/^no(?=-|$)/, 'nb')
    if (tag.startsWith('zh-hant') || tag === 'zh-hk' || tag === 'zh-mo') {
      if (locales[tag]) return [tag, locales[tag]]
      if (locales['zh-tw']) return ['zh-tw', locales['zh-tw']]
    }
    if (locales[tag]) return [tag, locales[tag]]
    const base = tag.split('-')[0]
    if (locales[base]) return [base, locales[base]]
    if (locales[originalBase]) return [originalBase, locales[originalBase]]
  }
  return locales.en ? ['en', locales.en] : null // English is the required fallback.
}

export function formatOfferValue(offer, locale, currency = 'USD') {
  if (!offer.value.includes('{amount}')) return offer.value
  const selected = Object.hasOwn(offer.amounts || {}, currency) ? currency : 'USD'
  const amount = offer.amounts?.[selected]
  if (typeof amount !== 'number' || !Number.isFinite(amount)) return ''
  const formatted = new Intl.NumberFormat(locale, { style: 'currency', currency: selected, minimumFractionDigits: 0 }).format(amount)
  return offer.value.replaceAll('{amount}', formatted)
}

export function mountConversion(config) {
  if(config.rotation)return mountRotation(config)
  const noop = () => {}
  if (navigator.webdriver || /bot\b|crawler|spider|headless/i.test(navigator.userAgent)) return noop
  const selected = selectLocale(config.locales, navigator.languages?.length ? navigator.languages : [navigator.language])
  if (!selected) return noop
  const [lang, copy] = selected
  const key = 'slim_conversion_dismissed'
  try { if (Number(sessionStorage.getItem(key)) > Date.now()) return noop } catch (_) {}
  const abort = new AbortController()
  const { signal } = abort
  const hosts = []
  let timer, overlay, dialog, previousFocus, resizeObserver, shown = false
  const started = performance.now()
  const evidence = new Set()
  let lastEvidence = -1000, pointer, initialScroll = window.scrollY
  const dispose = () => {
    abort.abort()
    clearTimeout(timer)
    resizeObserver?.disconnect()
    if (dialog?.open) {
      dialog.close()
      if (previousFocus?.isConnected) previousFocus.focus({ preventScroll: true })
    }
    hosts.forEach(host => host.remove())
  }
  const dismissAll = () => {
    try { sessionStorage.setItem(key, String(Date.now() + 30 * 60 * 1000)) } catch (_) {}
    dispose()
  }
  function node(tag, text, className) {
    const el = document.createElement(tag)
    if (text) el.textContent = text
    if (className) el.className = className
    return el
  }
  function root(host) {
    const shadow = host.attachShadow({ mode: 'closed' })
    const style = node('style')
    style.textContent = styles
    shadow.append(style)
    host.lang = lang
    host.dir = /^(ar|he|fa|ur)(-|$)/.test(lang) ? 'rtl' : 'ltr'
    hosts.push(host)
    return shadow
  }
  function closeButton(action) {
    const button = node('button', '', 'close')
    button.type = 'button'
    button.setAttribute('aria-label', copy.close)
    button.innerHTML = '<svg width="20" height="20" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><path d="m6 6 12 12M18 6 6 18"/></svg>'
    button.addEventListener('click', action, { signal })
    return button
  }
  function link(offer, label = copy.cta) {
    const a = node('a', label, 'cta')
    a.href = offer.url
    a.rel = 'sponsored noopener'
    return a
  }
  function compact(kind, index = 0) {
    const section = node('aside', '', `surface ${kind}`)
    section.setAttribute('aria-label', copy.title)
    const offer = copy.offers[index % copy.offers.length]
    const body = node('div', '', 'body')
    body.append(node('span', offer.label, 'label'), node('strong', formatOfferValue(offer, lang, config.currency || 'USD'), 'value'))
    const detail = node('p', copy.details, 'details')
    body.append(detail)
    section.append(body, link(offer))
    if (kind !== 'inline') section.append(closeButton(() => section.remove()))
    return section
  }
  function showPopup(shadow) {
    dialog = node('dialog', '', 'surface popup')
    const backdrop = config.backdrop || {}
    const enabled = backdrop.enabled !== false
    const opacity = Math.max(0, Math.min(95, Number(backdrop.opacity ?? 65))) / 100
    const blur = Math.max(0, Math.min(24, Number(backdrop.blur ?? 6)))
    dialog.style.setProperty('--backdrop-color', enabled ? `rgb(0 0 0 / ${opacity})` : 'transparent')
    dialog.style.setProperty('--backdrop-blur', enabled ? `${blur}px` : '0px')
    let plate
    if (backdrop.blockClicks === false) {
      plate = node('div', '', 'popup-backdrop')
      plate.style.cssText = `position:fixed;inset:0;pointer-events:none;background:${enabled ? `rgb(0 0 0 / ${opacity})` : 'transparent'};backdrop-filter:blur(${enabled ? blur : 0}px);-webkit-backdrop-filter:blur(${enabled ? blur : 0}px)`
      shadow.append(plate)
    }
    const heading = node('h2', copy.title)
    heading.id = 'conversion-title'
    dialog.setAttribute('aria-labelledby', heading.id)
    dialog.append(closeButton(() => dialog.close()), heading)
    const form = node('form')
    const group = node('fieldset')
    const legend = node('legend', copy.title, 'sr-only')
    group.append(legend)
    copy.offers.forEach((offer, i) => {
      const label = node('label', '', 'offer')
      const radio = node('input')
      radio.type = 'radio'
      radio.name = 'offer'
      radio.value = String(i)
      radio.checked = i === 0
      const body = node('span', '', 'body')
      body.append(node('span', offer.label, 'label'), node('strong', formatOfferValue(offer, lang, config.currency || 'USD'), 'value'))
      label.append(radio, body)
      group.append(label)
    })
    const submit = node('button', copy.cta, 'cta')
    submit.type = 'submit'
    const no = node('button', copy.dismiss, 'decline')
    no.type = 'button'
    no.addEventListener('click', dismissAll, { signal })
    form.append(group, node('p', copy.details, 'details'), submit, no)
    form.addEventListener('submit', event => {
      event.preventDefault()
      const index = Number(new FormData(form).get('offer'))
      window.location.assign(copy.offers[index].url)
    }, { signal })
    dialog.append(form)
    shadow.append(dialog)
    previousFocus = document.activeElement
    dialog.addEventListener('close', () => {
      plate?.remove()
      overlay.classList.remove('popup-active')
      if (signal.aborted) return
      try { sessionStorage.setItem('slim_conversion_popup', String(Date.now() + 30 * 60 * 1000)) } catch (_) {}
      if (previousFocus?.isConnected) previousFocus.focus({ preventScroll: true })
    }, { signal })
    overlay.classList.add('popup-active')
    if (backdrop.blockClicks === false) {
      dialog.show()
      dialog.querySelector('button')?.focus({ preventScroll: true })
      document.addEventListener('keydown', event => { if (event.key === 'Escape' && dialog.open) dialog.close() }, { signal })
    } else dialog.showModal()
  }
  function show() {
    if (shown || signal.aborted || document.visibilityState !== 'visible' || evidence.size < 2) return
    if (performance.now() - started < config.delay * 1000) return
    shown = true
    window.removeEventListener('pointermove', track)
    window.removeEventListener('pointerdown', track)
    window.removeEventListener('keydown', track)
    window.removeEventListener('scroll', track)
    overlay = node('div')
    // Popover puts floating elements in the browser top layer, above page z-index.
    overlay.setAttribute('popover', 'manual')
    overlay.style.cssText = 'position:fixed;inset:0;width:100%;height:100%;max-width:none;max-height:none;margin:0;padding:0;border:0;background:transparent;overflow:visible;pointer-events:none;z-index:2147483647;color-scheme:dark'
    const shadow = root(overlay)
    document.body.append(overlay)
    if (typeof overlay.showPopover === 'function') overlay.showPopover()
    else overlay.removeAttribute('popover')
    const sticky = config.formats.includes('sticky') ? compact('sticky') : null
    const card = config.formats.includes('card') ? compact('card', 1) : null
    if (sticky) shadow.append(sticky)
    if (card) shadow.append(card)
    if (sticky && card && typeof ResizeObserver !== 'undefined') {
      const arrange = () => {
        const bottom = sticky.isConnected ? Math.max(16, innerHeight - sticky.getBoundingClientRect().top + 16) : 16
        card.style.bottom = `${bottom}px`
        card.style.maxHeight = `calc(100dvh - ${bottom + 20}px)`
      }
      resizeObserver = new ResizeObserver(arrange)
      resizeObserver.observe(sticky)
      window.addEventListener('resize', arrange, { signal })
      arrange()
    }
    if (config.formats.includes('inline')) {
      // Prefer meaningful content boundaries; never insert inside links/forms.
      const container = document.querySelector('main article, article, main, [role="main"]') || document.body
      const candidates = Array.from(container.querySelectorAll('p, section, h2'))
        .filter(el => !el.closest('form, button, a, aside, nav, header, footer, [hidden], [aria-hidden="true"]') && el.getBoundingClientRect().height > 0)
      const count = Math.min(config.inlineCount, candidates.length)
      for (let i = 0; i < config.inlineCount; i++) {
        const host = node('div')
        host.setAttribute('data-slim-conversion', '')
        host.style.cssText = 'display:block;position:relative;isolation:isolate;z-index:2147483647;margin-block:24px;width:100%;clear:both'
        const content = root(host)
        content.append(compact('inline', i))
        if (i < count) candidates[Math.floor(i * candidates.length / count)].after(host)
        else container.append(host)
      }
    }
    let popupSeen = false
    try { popupSeen = Number(sessionStorage.getItem('slim_conversion_popup')) > Date.now() } catch (_) {}
    if (config.formats.includes('popup') && !popupSeen && typeof HTMLDialogElement !== 'undefined' && typeof HTMLDialogElement.prototype.showModal === 'function') showPopup(shadow)
  }
  function track(event) {
    if (!event.isTrusted || document.visibilityState !== 'visible') return
    const now = performance.now()
    let kind = event.type
    if (kind === 'pointermove') {
      if (!pointer) { pointer = [event.clientX, event.clientY]; return }
      if (Math.hypot(event.clientX - pointer[0], event.clientY - pointer[1]) < 30) return
      kind = 'pointer'
    }
    if (kind === 'pointerdown') kind = 'gesture'
    if (kind === 'keydown') {
      if (event.repeat || ['Shift', 'Control', 'Alt', 'Meta', 'Tab'].includes(event.key)) return
      kind = 'gesture'
    }
    if (kind === 'scroll' && Math.abs(window.scrollY - initialScroll) < 50) return
    if (now - lastEvidence < 500) return
    evidence.add(kind)
    lastEvidence = now
    show()
  }
  for (const event of ['pointermove', 'pointerdown', 'keydown', 'scroll']) {
    window.addEventListener(event, track, { signal, passive: true })
  }
  document.addEventListener('visibilitychange', show, { signal })
  timer = setTimeout(show, config.delay * 1000)
  return dispose
}

const styles = `
:host{font-family:Arial,Helvetica,sans-serif;color:#f7f7f8;line-height:1.4;font-size:16px;text-align:start;color-scheme:dark}
*,*::before,*::after{box-sizing:border-box}button,a,input{font:inherit}button,a{-webkit-tap-highlight-color:transparent}button{cursor:pointer}a{color:inherit}::selection{background:#006fe6;color:#fff}
:host(.popup-active) .sticky,:host(.popup-active) .card{visibility:hidden}
.surface{background:#111214;color:#f7f7f8;border:0;border-radius:16px;padding:24px;pointer-events:auto;box-shadow:0 12px 40px #0005;overflow-wrap:anywhere}
.body{display:flex;flex-direction:column;min-width:0;gap:4px}.label{color:#c5c7cc;font-size:14px}.value{font-size:clamp(18px,2.4vw,26px);font-weight:700;line-height:1.25}.details{color:#bfc3ca;font-size:12px;line-height:1.5;margin:12px 0}
.cta{display:inline-flex;align-items:center;justify-content:center;background:#006fe6;color:#fff;min-height:48px;padding:12px 24px;text-decoration:none;border:0;border-radius:999px;font-weight:700;text-align:center;line-height:1.25;white-space:normal;overflow-wrap:anywhere}
.cta:hover{background:#0065d4}.cta:active{background:#0055b3}a:focus-visible,button:focus-visible,input:focus-visible{outline:3px solid #a9d2ff;outline-offset:4px}
.close{position:absolute;inset-inline-end:12px;top:12px;display:grid;place-items:center;width:44px;height:44px;background:transparent;color:#bfc3ca;border:0;border-radius:50%}.close:hover{color:#fff;background:#ffffff14}.close svg{pointer-events:none}
.sticky{position:fixed;inset-inline: max(16px,env(safe-area-inset-left)) max(16px,env(safe-area-inset-right));bottom:max(16px,env(safe-area-inset-bottom));max-width:960px;max-height:calc(100dvh - 32px);overflow:auto;margin-inline:auto;display:flex;gap:24px;align-items:center;padding:20px 64px 20px 24px}.sticky .body{flex:1}.sticky .details{margin:2px 0 0}.sticky .cta{max-width:40%}
.card{position:fixed;inset-inline-end:max(20px,env(safe-area-inset-right));bottom:max(20px,env(safe-area-inset-bottom));width:320px;max-height:calc(100dvh - 40px);overflow:auto;padding-top:52px}.card .cta{width:100%;margin-top:12px}
.inline{display:flex;flex-wrap:wrap;align-items:center;gap:20px;box-shadow:none;border-radius:12px;padding:24px;max-width:100%;position:relative;z-index:2147483647}.inline .body{flex:1 1 200px}.inline .details{margin-bottom:0}.inline .cta{flex:0 1 auto}
.popup{position:fixed;inset:0;margin:auto;width:min(560px,calc(100vw - 32px));max-width:calc(100vw - 32px);max-height:calc(100dvh - 32px - env(safe-area-inset-top) - env(safe-area-inset-bottom));overflow:auto;overscroll-behavior:contain;padding:40px;scrollbar-color:#6d737d #111214;scrollbar-width:thin}
.popup::backdrop{background:var(--backdrop-color,#000b);backdrop-filter:blur(var(--backdrop-blur,6px));-webkit-backdrop-filter:blur(var(--backdrop-blur,6px))}.popup h2{font-size:clamp(24px,3.5vw,34px);line-height:1.15;margin:4px 32px 28px 0;font-weight:700;text-wrap:balance}.popup fieldset{padding:0;margin:0;border:0;display:grid;gap:12px}.offer{display:flex;align-items:center;gap:14px;background:#242528;border:2px solid transparent;border-radius:12px;padding:18px;cursor:pointer}.offer:has(input:checked){border-color:#379bff;background:#1c2027}.offer input{width:24px;height:24px;flex:0 0 24px;accent-color:#379bff;margin:0}.offer .value{font-size:clamp(18px,2.6vw,23px)}.popup .cta{width:100%;margin-top:12px;font-size:18px}.decline{display:block;border:0;background:none;color:#c5c7cc;text-decoration:underline;text-underline-offset:3px;margin:12px auto 0;min-height:44px;padding:8px}.decline:hover{color:#fff}.sr-only{position:absolute;width:1px;height:1px;overflow:hidden;clip-path:inset(50%)}
@media(min-width:700px) and (prefers-reduced-motion:no-preference){.popup[open]{animation:arrive .22s cubic-bezier(.16,1,.3,1)}@keyframes arrive{from{transform:translateY(12px);opacity:.7}to{transform:translateY(0);opacity:1}}}
@media(max-width:699px),(max-height:600px){.card{display:none}.popup{padding:24px}.popup h2{margin-bottom:20px}.offer{padding:14px}.sticky{gap:12px;padding:16px 52px 16px 16px}.sticky .value{font-size:18px}.sticky .details{display:none}.sticky .cta{padding:12px 16px;font-size:14px}.inline{padding:20px}.inline .cta{width:100%}}
@media(max-width:359px){.sticky{flex-wrap:wrap;inset-inline:8px;bottom:max(8px,env(safe-area-inset-bottom))}.sticky .cta{max-width:none;width:100%}.popup{width:calc(100vw - 16px);max-width:calc(100vw - 16px);padding:20px}.offer{gap:10px;padding:12px}}
`
