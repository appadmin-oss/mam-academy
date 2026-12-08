/* ── one dropdown everywhere: every native <select> (forms, settings, filters) opens the same menu as the
   rest of the console. The select stays underneath for the value, validation and change events. ── */
function dropifySelect(sel){if(sel.dataset.dd||sel.multiple||sel.closest('.door'))return;sel.dataset.dd='1';
 const b=document.createElement('button');b.type='button';b.className='dd-field';b.setAttribute('aria-haspopup','listbox');b.setAttribute('aria-expanded','false');
 if(sel.id)b.setAttribute('aria-labelledby',(document.querySelector('label[for="'+sel.id+'"]')||{}).id||'');
 const lab=()=>{const o=sel.options[sel.selectedIndex];b.innerHTML='<span>'+esc(o?o.text:'Choose…')+'</span>'+ic('chevron-down')};lab();
 sel.classList.add('dd-native');sel.tabIndex=-1;sel.setAttribute('aria-hidden','true');sel.insertAdjacentElement('afterend',b);
 const chev=sel.parentElement.querySelector('.mf-chev');if(chev)chev.style.display='none';
 b.addEventListener('click',e=>{e.preventDefault();e.stopPropagation();b.setAttribute('aria-expanded','true');
  Dd.open(b,{items:[...sel.options].map(o=>({id:o.value,label:o.text,disabled:o.disabled})),selected:[sel.value],filter:'auto',
   onPick:id=>{sel.value=id;lab();b.setAttribute('aria-expanded','false');sel.dispatchEvent(new Event('input',{bubbles:true}));sel.dispatchEvent(new Event('change',{bubbles:true}));b.focus()}})});
 sel.addEventListener('change',lab)}
new MutationObserver(()=>{document.querySelectorAll('.cl select:not([data-dd]),#app select:not([data-dd]),.md select:not([data-dd]),[role=dialog] select:not([data-dd])').forEach(dropifySelect)}).observe(document.body,{childList:true,subtree:true});

/* Esc closes only the open menu, not the dialog under it; Enter picks the highlighted item */
window.addEventListener('keydown',e=>{if(typeof Dd==='undefined'||!Dd.isOpen)return;
 if(e.key==='Escape'){e.preventDefault();e.stopImmediatePropagation();Dd.close();return}
 if(e.key==='Enter'&&!e.isComposing){const a=document.querySelector('.dd .dd-i.act');if(a){e.preventDefault();e.stopImmediatePropagation();a.click()}}},true);
