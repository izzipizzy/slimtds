const aliases = {iw:'he',in:'id',ji:'yi',no:'nb',tl:'fil'}

// Preserve browser preference order and script variants before falling back to English.
export function resolveLanguage(catalog, preferences=[]) {
  for (const preference of preferences) {
    if (typeof preference !== 'string') continue
    let locale
    try { locale = new Intl.Locale(preference.replaceAll('_','-')) } catch { continue }
    const base=aliases[locale.language]||locale.language
    const candidates=[locale.toString().toLowerCase()]
    if(base==='zh') candidates.push(locale.script==='Hant'||(!locale.script&&['TW','HK','MO'].includes(locale.region))?'zh-tw':'zh')
    if(locale.script)candidates.push(`${base}-${locale.script.toLowerCase()}`)
    candidates.push(base)
    const language=candidates.find(key=>Object.hasOwn(catalog,key))
    if(language){
      const script=locale.maximize().script
      return {language,locale:locale.baseName,direction:['Arab','Hebr','Thaa','Nkoo','Adlm','Rohg','Syrc','Mand'].includes(script)?'rtl':'ltr'}
    }
  }
  return {language:'en',locale:'en',direction:'ltr'}
}

export function languageNames(catalog, displayLanguage='en') {
  const names=new Intl.DisplayNames([displayLanguage],{type:'language'})
  return Object.fromEntries(Object.keys(catalog).map(code=>[code,names.of(code)]))
}
