// The figures are source values or explicitly labelled, manually configured preview amounts.
export function eligibleOffers(data) { return data.offers.filter(o => o.category === 'casino' && (['spins','percentage'].includes(o.valueType) || (o.currency && Number.isFinite(o.previewAmounts?.USD)))) }
export function resolveCurrency(data, country, offers) {
  const requested = data.countryCurrencies[country] || 'USD'
  const monetary = offers.filter(o => !['spins','percentage'].includes(o.valueType))
  const effective = monetary.every(o => Number.isFinite(o.previewAmounts?.[requested])) ? requested : 'USD'
  return { requested, effective, fallback: requested !== effective, demo: monetary.some(o => o.verifiedAmounts?.[effective] !== o.previewAmounts?.[effective]) }
}
export function formatAmount(offer, language, currency) {
  if (offer.valueType === 'spins') return new Intl.NumberFormat(language).format(offer.numericValue)
  if (offer.valueType === 'percentage') return new Intl.NumberFormat(language, {style:'percent',maximumFractionDigits:0}).format(offer.numericValue / 100)
  return new Intl.NumberFormat(language, { style: 'currency', currency, maximumFractionDigits: 0 }).format(offer.previewAmounts[currency])
}
export function uniqueSelection(pool, requested, count) {
  const selected = []
  for (const id of [...requested, ...pool.map(o => o.id)]) {
    if (pool.some(o => o.id === id) && !selected.includes(id)) selected.push(id)
    if (selected.length === count) return selected
  }
  throw new Error('Not enough distinct casino offers')
}
