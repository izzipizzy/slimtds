// Offer Studio editor: picks designs, offer texts and artwork for the PopUp plugin and saves them
// to /admin/plugins/studio. PopUp keeps timing, bot checks, campaign opt-in and the click destination.
// Preview uses the production popup renderer (runtime.html) through the same postMessage contract.
const $ = s => document.querySelector(s)
const FORMAT = {'Sticky bar':'sticky','Floating card':'card','Inline':'inline','Inline selector':'inline','Banner':'inline','Poster':'inline'}
const FORMATS = [['all','Все'],['popup','Попап'],['sticky','Стики снизу'],['inline','В тексте'],['card','Карточка']]
const FORMAT_LABEL = Object.fromEntries(FORMATS)
const KIND = [['all','Все'],['scene','Сцены'],['object','Предметы'],['character','Персонажи'],['background','Фоны']]
const TYPE = {spins:'Фриспины',percentage:'Процент',money:'Деньги'}
const LANG = {en:'English',ru:'Русский',es:'Español',fr:'Français',de:'Deutsch',pt:'Português','pt-br':'Português (BR)',it:'Italiano',pl:'Polski',tr:'Türkçe',uk:'Українська',ja:'日本語',ko:'한국어',zh:'中文',ar:'العربية',hi:'हिन्दी',nl:'Nederlands',sv:'Svenska',fi:'Suomi',cs:'Čeština'}
const COUNTRIES = ['US','GB','DE','ES','FR','IT','BR','MX','AR','CL','CA','AU','PL','TR','JP','IN','RU','UA','KZ']
const THUMB_ART = ['source-1','source-2','source-4']

const formatOf = t => FORMAT_LABEL[t.format] && t.format !== 'all' ? t.format : FORMAT[t.format] || 'popup'
const artId = a => a.file.split('/').pop().split('.')[0]
const shuffle = a => { const r = [...a]; for (let i = r.length - 1; i > 0; i--) { const j = Math.floor(Math.random() * (i + 1)); [r[i], r[j]] = [r[j], r[i]] } return r }
const esc = s => String(s ?? '').replace(/[&<>"']/g, c => ({'&':'&amp;','<':'&lt;','>':'&gt;','"':'&quot;',"'":'&#39;'}[c]))
const plural = (n, one, few, many) => { const m10 = n % 10, m100 = n % 100; return m10 === 1 && m100 !== 11 ? one : m10 >= 2 && m10 <= 4 && (m100 < 12 || m100 > 14) ? few : many }

// Inside TDS the editor is served from /plugins/studio/ and talks to the admin API; the local
// preview server (scripts/preview-offer-studio.mjs) answers the same contract at api/studio.
const API = location.pathname.startsWith('/plugins/studio/') ? '/admin/plugins/studio' : 'api/studio'
let remote
try {
  const response = await fetch(API, {credentials: 'same-origin', headers: {Accept: 'application/json'}})
  if (!response.ok || !response.headers.get('content-type')?.includes('json')) throw new Error(String(response.status))
  remote = await response.json()
} catch {
  document.querySelector('.layout').innerHTML = '<p class="blocked">Нужно войти в админку TDS. <a href="/admin/login">Войти</a>, затем откройте Offer Studio снова.</p>'
  throw new Error('Offer Studio: admin session required')
}
const {templates, offers, art: artList, countryCurrencies, languages} = remote.catalog
const library = {art: artList, countryCurrencies}
const ready = offers.filter(o => o.usable), locked = offers.filter(o => !o.usable)
const state = {
  enabled: remote.enabled, filter: 'all', kind: 'all', query: '', count: remote.set.count, device: innerWidth < 640 ? 'mobile' : 'desktop',
  lang: 'ru', country: 'ES', opacity: remote.set.backdrop.opacity, blur: remote.set.backdrop.blur, previewLayout: null,
  layouts: new Set(remote.set.layouts), offers: new Set(remote.set.offers), art: new Set(remote.set.art),
}
// dirty: differs from saved; edited: changed in this tab; revision counts edits so a save only clears what it sent.
let dirty = !remote.saved, edited = false, revision = 0, saving = false // one save at a time: a late response must not overwrite a newer save
const amounts = Object.fromEntries(ready.filter(o => o.valueType === 'money').map(o => [o.id, o.verifiedAmounts]))

function segmented(el, items, get, set) {
  el.innerHTML = items.map(([v, label, n]) => `<button type="button" role="radio" data-v="${v}">${esc(label)}${n != null ? `<small>${n}</small>` : ''}</button>`).join('')
  const sync = () => el.querySelectorAll('button').forEach(b => b.setAttribute('aria-checked', String(b.dataset.v === String(get()))))
  el.onclick = e => { const b = e.target.closest('button'); if (!b) return; set(b.dataset.v); sync() }
  sync()
}

// Renders one production popup inside an iframe; resolves the ready → render handshake.
function mountRuntime(container, combination, {visible = true} = {}) {
  const frame = document.createElement('iframe')
  frame.src = 'runtime.html'
  frame.title = 'Превью попапа'
  frame.loading = 'lazy'
  frame.tabIndex = -1
  const onMessage = e => {
    if (e.source !== frame.contentWindow) return
    if (e.data?.type === 'slim-rotation-ready') {
      const currency = library.countryCurrencies[state.country] || 'USD'
      frame.contentWindow.postMessage({type:'slim-rotation-render', combination, amounts, country:state.country, currency, visible, languages:[state.lang]}, '*')
    }
  }
  addEventListener('message', onMessage)
  frame.dispose = () => removeEventListener('message', onMessage)
  container.append(frame)
  return frame
}

function thumbCombination(layout) {
  const pool = ready.slice(0, 3).map(o => o.id)
  return {layout, offerIds: pool, artIds: THUMB_ART, motion: false}
}

// ---------- Step 1: designs ----------
function renderFilters() {
  const counts = templates.reduce((m, t) => (m[formatOf(t)] = (m[formatOf(t)] || 0) + 1, m), {all: templates.length})
  segmented($('#filters'), FORMATS.map(([v, l]) => [v, l, counts[v] || 0]), () => state.filter, v => { state.filter = v; renderGallery() })
}
function renderGallery() {
  const gallery = $('#gallery')
  gallery.querySelectorAll('iframe').forEach(f => f.dispose?.())
  gallery.innerHTML = ''
  for (const t of templates.filter(t => state.filter === 'all' || formatOf(t) === state.filter)) {
    const tile = document.createElement('article')
    tile.className = 'tile' + (state.layouts.has(t.id) ? ' on' : '') + (state.previewLayout === t.id ? ' previewing' : '')
    tile.innerHTML = `<button class="thumb" type="button" aria-label="Показать «${esc(t.name)}» в превью"></button>
      <div class="tile-foot"><label><input class="check" type="checkbox" ${state.layouts.has(t.id) ? 'checked' : ''}><span class="tile-name">${esc(t.name)}</span></label><span class="tag">${FORMAT_LABEL[formatOf(t)]}</span></div>`
    mountRuntime(tile.querySelector('.thumb'), thumbCombination(t.id), {visible: false})
    tile.querySelector('.thumb').onclick = () => { state.previewLayout = t.id; renderGallery(); renderPreview() }
    tile.querySelector('input').onchange = e => {
      e.target.checked ? state.layouts.add(t.id) : state.layouts.delete(t.id)
      tile.classList.toggle('on', e.target.checked)
      if (e.target.checked) state.previewLayout = t.id
      update()
    }
    gallery.append(tile)
  }
}

// ---------- Step 2: offer texts ----------
const nf = new Intl.NumberFormat('ru-RU')
const offerText = o => {
  if (o.valueType === 'spins') return `${nf.format(o.numericValue)} фриспинов`
  if (o.valueType === 'percentage') return `Бонус ${o.numericValue}%` + (o.freeSpins ? ` + ${nf.format(o.freeSpins)} фриспинов` : '')
  const money = o.verifiedAmounts?.USD != null ? '$' + nf.format(o.verifiedAmounts.USD) : (o.amount || '')
  return [o.match && /%/.test(o.match) ? `${o.match} до ${money}` : money, o.freeSpins ? `${nf.format(o.freeSpins)} фриспинов` : ''].filter(Boolean).join(' + ')
}
const usd = o => o.valueType === 'money' ? (o.verifiedAmounts?.USD != null ? '$' + o.verifiedAmounts.USD.toLocaleString('en-US') : '—') : ''
function offerRow(o, enabled) {
  const on = enabled && state.offers.has(o.id)
  return `<tr class="${on ? 'on' : ''}" data-id="${o.id}"><td class="c"><input class="check" type="checkbox" aria-label="${esc(offerText(o))}" ${on ? 'checked' : ''} ${enabled ? '' : 'disabled'}></td>
    <td class="text">${esc(offerText(o))}<small>${esc(o.scope || '')}</small></td><td>${TYPE[o.valueType] || ''}</td><td class="num">${usd(o)}</td></tr>`
}
function renderOffers() {
  const q = state.query.trim().toLowerCase()
  const match = o => !q || offerText(o).toLowerCase().includes(q)
  $('#offers').innerHTML = ready.filter(match).map(o => offerRow(o, true)).join('') || `<tr><td colspan="4" class="hint">Ничего не найдено</td></tr>`
  const hidden = locked.filter(match)
  $('#locked-wrap').hidden = !hidden.length
  $('#locked-summary').textContent = `Ещё ${hidden.length} ${plural(hidden.length, 'оффер', 'оффера', 'офферов')} без проверенной суммы`
  $('#offers-locked').innerHTML = hidden.map(o => offerRow(o, false)).join('')
}
$('#offers').onchange = e => {
  const tr = e.target.closest('tr'); if (!tr) return
  e.target.checked ? state.offers.add(tr.dataset.id) : state.offers.delete(tr.dataset.id)
  tr.classList.toggle('on', e.target.checked); update()
}
$('#offer-search').oninput = e => { state.query = e.target.value; renderOffers() }

// ---------- Step 3: artwork ----------
function renderArt() {
  const counts = library.art.reduce((m, a) => (m[a.kind] = (m[a.kind] || 0) + 1, m), {all: library.art.length})
  segmented($('#art-filters'), KIND.map(([v, l]) => [v, l, counts[v] || 0]), () => state.kind, v => { state.kind = v; renderArt() })
  $('#art').innerHTML = library.art.filter(a => state.kind === 'all' || a.kind === state.kind).map(a => {
    const id = artId(a), on = state.art.has(id)
    return `<label class="${on ? 'on' : ''}" data-id="${id}"><img src="${esc(a.file)}" alt="" loading="lazy"><input class="check" type="checkbox" aria-label="${esc(a.name)}" ${on ? 'checked' : ''}><span>${esc(a.name)}</span></label>`
  }).join('')
}
$('#art').onchange = e => {
  const l = e.target.closest('label'); if (!l) return
  e.target.checked ? state.art.add(l.dataset.id) : state.art.delete(l.dataset.id)
  l.classList.toggle('on', e.target.checked); update()
}

// ---------- Preview ----------
let previewFrame
function renderPreview() {
  const stage = $('#stage')
  previewFrame?.dispose?.()
  stage.className = 'stage ' + state.device
  stage.innerHTML = '<div class="site" aria-hidden="true">' + '<i></i>'.repeat(14) + '</div>'
  const layouts = [...state.layouts], offerIds = [...state.offers], artIds = [...state.art]
  const problem = !layouts.length && !state.previewLayout ? 'Отметьте хотя бы один дизайн' : offerIds.length < 2 ? 'Нужно минимум два текста оффера' : !artIds.length ? 'Отметьте хотя бы одну картинку' : ''
  if (problem) { stage.insertAdjacentHTML('beforeend', `<p class="empty">${problem}</p>`); $('#caption').textContent = ''; previewFrame = null; return }
  const layout = state.previewLayout ?? layouts[Math.floor(Math.random() * layouts.length)]
  const t = templates.find(x => x.id === layout)
  if (formatOf(t) === 'popup' && state.opacity + state.blur > 0) {
    const plate = document.createElement('div')
    plate.style.cssText = `position:absolute;inset:0;background:rgb(0 0 0/${state.opacity / 100});backdrop-filter:blur(${state.blur}px)`
    stage.append(plate)
  }
  const picked = shuffle(offerIds).slice(0, Math.min(state.count, offerIds.length))
  const combination = {layout, offerIds: picked, artIds: picked.map(() => artIds[Math.floor(Math.random() * artIds.length)]), motion: true}
  previewFrame = mountRuntime(stage, combination)
  previewFrame.loading = 'eager'
  previewFrame.dataset.format = formatOf(t)
  fitStage()
  $('#caption').innerHTML = `<b>${esc(t.name)}</b> · ${FORMAT_LABEL[formatOf(t)]} · ${picked.length} ${plural(picked.length, 'оффер', 'оффера', 'офферов')}` + (state.layouts.has(layout) ? '' : ' · <span class="warn">не в ротации</span>')
}

// Desktop preview renders at a real desktop width and is scaled down to fit the panel.
const DESKTOP = 1280
function fitStage() {
  const stage = $('#stage')
  if (!previewFrame || state.device !== 'desktop') return
  const k = stage.clientWidth / DESKTOP, full = stage.clientHeight / k
  // Sticky bars hug the bottom edge and floating cards the bottom-right corner, as on a real site.
  const box = {popup: [0, DESKTOP, full], inline: [0, DESKTOP, full], sticky: [full - 300, DESKTOP, 300], card: [full - 620, 440, 620]}[previewFrame.dataset.format] || [0, DESKTOP, full]
  Object.assign(previewFrame.style, {top: box[0] * k + 'px', left: (DESKTOP - box[1]) * k + 'px', width: box[1] + 'px', height: box[2] + 'px', transform: `scale(${k})`, transformOrigin: '0 0'})
}
new ResizeObserver(fitStage).observe(document.querySelector('#stage'))

function renderSummary() {
  const L = state.layouts.size, O = state.offers.size, A = state.art.size
  $('#layouts-count').innerHTML = `<b>${L}</b> из ${templates.length}`
  $('#offers-count').innerHTML = `<b>${O}</b> из ${ready.length} доступных`
  $('#art-count').innerHTML = `<b>${A}</b> из ${library.art.length}`
  const formats = [...new Set(templates.filter(t => state.layouts.has(t.id)).map(formatOf))].map(f => FORMAT_LABEL[f].toLowerCase())
  const ok = L && O >= 2 && A
  $('#summary').innerHTML = ok
    ? `Каждый показ — случайный дизайн из <b>${L}</b> (${formats.join(', ')}), в нём <b>${Math.min(state.count, O)}</b> ${plural(Math.min(state.count, O), 'оффер', 'оффера', 'офферов')} из <b>${O}</b> с картинками из <b>${A}</b>. При повторном показе дизайн сохраняется, меняются тексты.`
    : `<span class="warn">Нечего показывать — выберите дизайны, минимум два текста и картинку.</span>`
  $('#save').disabled = !ok || !dirty || saving
  $('#save').textContent = saving ? 'Сохраняю…' : dirty ? 'Сохранить' : 'Сохранено'
}

function renderMode() {
  $('#enabled').checked = state.enabled
  $('#enabled-text').textContent = state.enabled ? 'Свои дизайны включены' : 'Стандартные попапы'
  const note = !remote.popupEnabled
    ? 'Плагин PopUp выключен в настройках: посетители не видят никаких попапов. Включите его в «Настройки → Плагины».'
    : !state.enabled ? 'Студия выключена: посетители видят три стандартных попапа PopUp. Выбор ниже сохранится, но не будет показываться.' : ''
  $('#mode-note').textContent = note
  $('#mode-note').hidden = !note
  document.body.classList.toggle('studio-off', !state.enabled)
}

function update() { dirty = edited = true; revision++; renderSummary(); renderPreview() }

// ---------- Controls ----------
segmented($('#per-window'), [['2', '2 в окне'], ['3', '3 в окне']], () => state.count, v => { state.count = Number(v); update() })
segmented($('#device'), [['desktop', 'Десктоп'], ['mobile', 'Телефон']], () => state.device, v => { state.device = v; renderPreview() })
$('#lang').innerHTML = languages.filter(k => LANG[k]).map(k => `<option value="${k}" ${k === state.lang ? 'selected' : ''}>${LANG[k]}</option>`).join('')
$('#country').innerHTML = COUNTRIES.map(c => `<option value="${c}" ${c === state.country ? 'selected' : ''}>${c} · ${library.countryCurrencies[c] || 'USD'}</option>`).join('')
$('#lang').onchange = e => { state.lang = e.target.value; renderPreview() }
$('#country').onchange = e => { state.country = e.target.value; renderPreview() }
$('#shuffle').onclick = () => { state.previewLayout = null; renderPreview() }
for (const k of ['opacity', 'blur']) {
  const input = $('#' + k), out = $('#' + k + '-out')
  input.value = state[k]; out.textContent = state[k] + (k === 'blur' ? ' px' : ' %')
  input.oninput = () => { state[k] = Number(input.value); out.textContent = input.value + (k === 'blur' ? ' px' : ' %') }
  input.onchange = () => { dirty = edited = true; revision++; renderSummary(); renderPreview() }
}
$('#enabled').onchange = e => { state.enabled = e.target.checked; dirty = edited = true; revision++; renderMode(); renderSummary() }

let toastTimer
function toast(message) {
  const el = $('#toast')
  el.textContent = message
  el.classList.add('show'); clearTimeout(toastTimer); toastTimer = setTimeout(() => el.classList.remove('show'), 3200)
}
const ERRORS = {'Choose at least one design': 'Отметьте хотя бы один дизайн', 'Choose at least two offer texts': 'Нужно минимум два текста оффера',
  'Choose at least one image': 'Отметьте хотя бы одну картинку', 'Not enough offer texts for the number of offers per window': 'Текстов меньше, чем офферов в окне'}
$('#save').onclick = async () => {
  if (saving) return
  saving = true; renderSummary()
  const sent = revision
  const set = {layouts: [...state.layouts], offers: [...state.offers], art: [...state.art], count: Math.min(state.count, state.offers.size), backdrop: {opacity: state.opacity, blur: state.blur}}
  try {
    const response = await fetch(API, {method: 'POST', credentials: 'same-origin', headers: {'Content-Type': 'application/json', Accept: 'application/json', 'X-CSRF-Token': remote.csrf}, body: JSON.stringify({enabled: state.enabled, set})})
    const body = response.headers.get('content-type')?.includes('json') ? await response.json() : {}
    if (!response.ok) throw new Error(ERRORS[body.error] || body.error || (response.status === 403 ? 'Сессия устарела — обновите страницу' : 'Не удалось сохранить'))
    remote = {...remote, ...body}
    if (revision === sent) dirty = edited = false
    toast(revision !== sent ? 'Сохранено, но есть новые изменения — сохраните ещё раз' : state.enabled ? 'Сохранено. Посетители увидят новый набор при следующей загрузке страницы' : 'Сохранено. Студия выключена — показываются стандартные попапы')
  } catch (error) {
    toast(error.message)
  } finally { saving = false; renderSummary() }
}
addEventListener('beforeunload', e => { if (edited) e.preventDefault() })

renderMode(); renderFilters(); renderGallery(); renderOffers(); renderArt(); renderSummary(); renderPreview()
