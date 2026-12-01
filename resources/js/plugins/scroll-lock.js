// Fixed body also locks the background on iOS, where overflow:hidden alone
// does not reliably stop touch scrolling. Restore only properties we changed.
export function lockPageScroll(doc=document,win=window) {
  const root=doc.documentElement,body=doc.body,x=win.scrollX,y=win.scrollY
  const saved=[]
  function set(element,property,value){
    saved.push([element,property,element.style.getPropertyValue(property),element.style.getPropertyPriority(property)])
    element.style.setProperty(property,value,'important')
  }
  const gutter=Math.max(0,win.innerWidth-root.clientWidth)
  const padding=parseFloat(win.getComputedStyle(body).paddingRight)||0
  set(root,'scroll-behavior','auto')
  set(root,'overflow','hidden');set(root,'overscroll-behavior','none')
  set(body,'position','fixed');set(body,'top',`${-y}px`);set(body,'left',`${-x}px`)
  set(body,'width','100%');set(body,'overflow','hidden')
  if(gutter)set(body,'padding-right',`${padding+gutter}px`)
  let released=false
  return ()=>{
    if(released)return
    released=true
    // Keep scrolling instant until the original document position is restored.
    for(const [element,property,value,priority] of saved.slice(1).reverse()){
      if(value)element.style.setProperty(property,value,priority);else element.style.removeProperty(property)
    }
    win.scrollTo(x,y)
    const [element,property,value,priority]=saved[0]
    if(value)element.style.setProperty(property,value,priority);else element.style.removeProperty(property)
  }
}
