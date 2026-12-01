/** Loading convenience only: plugins still run independently of campaign/recording state. */
export function bootstrapPlugins(pixelScript) {
  if(!pixelScript?.src||window.__slimPluginsLoaded||window.__slimPluginsRequested||document.querySelector('script[data-slim-plugins]'))return null
  try {
    // The server supplies its canonical URL for first-party nginx proxies such as /a/p.js.
    const url=new URL(window.__slim?.pluginsUrl||'plugins.js',pixelScript.src)
    if(!['http:','https:'].includes(url.protocol))return null
    const script=document.createElement('script');script.src=url.href;script.defer=true;script.setAttribute('data-slim-plugins','')
    window.__slimPluginsRequested=true
    script.onerror=()=>{script.remove();window.__slimPluginsRequested=false}
    ;(document.head||document.documentElement).append(script)
    return script
  }catch{return null}
}
