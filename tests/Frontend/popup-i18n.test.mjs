import assert from 'node:assert/strict'
import {readFileSync} from 'node:fs'
import {localeCodes,englishFallback} from '../../resources/offer-studio/locale-data.js'
import {resolveLanguage,languageNames} from '../../resources/offer-studio/i18n.js'

const catalog=JSON.parse(readFileSync('resources/offer-studio/locales.json'))
const legacy=JSON.parse(readFileSync('resources/plugins/conversion-locales.json')).locales
assert.equal(Object.keys(catalog).length,77)
assert.deepEqual(localeCodes,Object.keys(catalog))
assert.deepEqual(englishFallback,catalog.en)
assert.deepEqual(Object.keys(catalog).sort(),Object.keys(legacy).sort(),'both runtimes retain the same language coverage')
for(const language of Object.keys(catalog)){
  assert.equal(resolveLanguage(catalog,[language]).language,language)
  for(const key of ['title','intro','upTo','spins','instant','first','package','welcome','cta','terms','close','previous','next'])assert.ok(catalog[language][key]?.trim(),`${language}: ${key}`)
  for(const key of ['welcome','first','package','threeDeposits','gameOfMonth','dailyLogin','spinsOnly'])assert.ok(catalog[language].scopes[key]?.trim(),`${language}: ${key}`)
}
for(const tag of ['zh-TW','zh-HK','zh-MO','zh-Hant-HK'])assert.equal(resolveLanguage(catalog,[tag]).language,'zh-tw')
assert.equal(resolveLanguage(catalog,['zh-Hans-TW']).language,'zh')
assert.equal(resolveLanguage(catalog,['pt-BR']).language,'pt-br')
assert.equal(resolveLanguage(catalog,['pt-PT']).language,'pt')
assert.equal(resolveLanguage(catalog,['xx','ca-ES','es-ES']).language,'ca')
assert.equal(resolveLanguage(catalog,['es-AR']).locale,'es-AR')
for(const tag of ['ar-SA','he-IL','fa-IR','ur-PK','iw-IL'])assert.equal(resolveLanguage(catalog,[tag]).direction,'rtl')
assert.equal(resolveLanguage(catalog,['no-NO']).language,'nb')
assert.equal(resolveLanguage(catalog,['in-ID']).language,'id')
assert.equal(resolveLanguage(catalog,['tl-PH']).language,'fil')
assert.equal(resolveLanguage(catalog,['bad tag',null,{},'zz-ZZ']).language,'en')
assert.equal(Object.keys(languageNames(catalog)).length,77)
const countries=JSON.parse(readFileSync('resources/plugins/country-currencies.json')).countries
const library=JSON.parse(readFileSync('resources/offer-studio/library.json'))
assert.equal(Object.keys(countries).length,255)
assert.deepEqual(library.countryCurrencies,countries)
for(const [country,currency] of Object.entries(countries)){
  assert.match(country,/^[A-Z]{2}$/)
  assert.match(currency,/^[A-Z]{3}$/)
  assert.ok(new Intl.NumberFormat('en',{style:'currency',currency}).format(100))
}
assert.equal(countries.AR,'ARS');assert.equal(countries.CL,'CLP')
console.log('PASS 77 languages in both catalogs, preference order, regional scripts, RTL, aliases, English fallback, 255 country currencies')
