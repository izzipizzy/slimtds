export default (options) => ({
  profile: options.profile || 'manual',
  rows: options.rows || [],
  baseUrl: options.url || '',
  callbackBase: options.callbackBase,
  copied: '',
  selectedEvent: options.profile === 'keitaro' ? 'conversion' : 'registration',
  showAllPostbacks: false,
  chooseProfile() {
    this.selectedEvent = this.profile === 'keitaro' ? 'conversion' : 'registration'
    this.rows = Object.entries(options.defaults[this.profile] || {}).map(([name, source]) => ({ name, source }))
  },
  addRow() { this.rows.push({ name: '', source: '' }) },
  get activeRows() { return this.profile === 'manual' ? [] : this.rows.filter(row => row.name && row.source) },
  queryParts() {
    const [base, ...fragments] = this.baseUrl.split('#')
    const q = base.indexOf('?')
    return { base, path: q < 0 ? base : base.slice(0, q), query: q < 0 ? [] : base.slice(q + 1).split('&'), fragment: fragments.length ? '#' + fragments.join('#') : '' }
  },
  key(part) { try { return decodeURIComponent(part.split('=')[0].replace(/\+/g, ' ')) } catch { return part.split('=')[0] } },
  get conflicts() {
    const query = this.queryParts().query
    return this.activeRows.filter(row => query.some(part => this.key(part) === row.name))
  },
  replaceConfigured() {
    const parts = this.queryParts()
    const keys = new Set(this.activeRows.map(row => row.name))
    const keep = parts.query.filter(part => part && !keys.has(this.key(part)))
    this.baseUrl = parts.path + (keep.length ? '?' + keep.join('&') : '') + parts.fragment
  },
  compose(sample = false) {
    const parts = this.queryParts()
    const keys = new Set(parts.query.map(part => this.key(part)))
    const added = this.activeRows.filter(row => !keys.has(row.name)).map(row => encodeURIComponent(row.name) + '=' + (sample ? encodeURIComponent(options.samples[row.source] || '') : '{' + row.source + '}'))
    let base = parts.base
    if (added.length) base += (!base.includes('?') ? '?' : /[?&]$/.test(base) ? '' : '&') + added.join('&')
    let url = base + parts.fragment
    if (sample) url = url.replace(/\{([a-z_]+)\}/g, (all, key) => key in options.samples ? encodeURIComponent(options.samples[key]) : all)
    return url
  },
  get templateUrl() { return this.compose() },
  get exampleUrl() { return this.compose(true) },
  get postbacks() {
    if (this.profile === 'manual') return []
    const clickName = this.activeRows.find(row => row.source === 'click_id')?.name || 'click_id'
    return (options.postbacks[this.profile] || []).map(item => ({
      ...item,
      url: item.url.replace('__CALLBACK_BASE__', this.callbackBase.replace(/\/$/, '')).replaceAll('${click_id}', '${' + clickName + '}'),
    }))
  },
  async copy(value, key) {
    try {
      await navigator.clipboard.writeText(value)
      this.copied = key
      setTimeout(() => { this.copied = '' }, 1500)
    } catch { this.copied = '' }
  },
})
