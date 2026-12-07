/* ── Dropdown: one adaptive menu for the whole console (GitHub ActionMenu + SelectPanel, in MAM portal style).
   Dd.open(anchor, cfg) — cfg:
     title        header text (shown when there is a filter, a multi-select, or on a phone)
     groups       [{label?, items:[{id,label,icon?,av?,desc?,count?,kbd?,danger?,disabled?,sub?:cfg}]}]  (or `items`)
     multi        checkboxes + Clear / Apply footer; otherwise picking closes
     selected     array of ids that start selected
     filter       true / false / 'auto' (default: on when more than 7 items)
     recentKey    remembers the last 3 picks under this key and lists them first under "Recent"
     onCreate     (text)=>{} — offers 'Add "text"' when the filter matches nothing exactly
     onPick       (ids|id, item)=>{}
   Adapts to where it opens: below the anchor, flipping above when there is more room there; slides sideways to
   stay on screen; caps its height to the space it has; on screens under 640px it becomes a bottom sheet.
   Keyboard: ↑ ↓ Home End move, ⏎ picks, Space toggles (multi), → opens a submenu, ← / Esc goes back or closes,
   typing goes to the filter (or jumps to the first match when there is none). Focus returns to the anchor.
   Motion (Emil): grows from the side it is attached to, 140ms ease-out, from scale .96; no motion when opened by
   keyboard or with reduced motion; closing is instant. ── */
const Dd=(()=>{
 let st=null;
 const ico=n=>typeof ic==='function'?ic(n):'';
 const norm=s=>String(s).toLowerCase().normalize('NFD').replace(/[̀-ͯ]/g,'');
 // fuzzy: every query character in order; score rewards word starts and runs. Returns null or {score, hits:[idx]}
 function fuzzy(text,q){if(!q)return {score:0,hits:[]};const t=norm(text),Q=norm(q);let i=0,score=0,hits=[],run=0;
  const sub=t.indexOf(Q);if(sub>=0){return {score:1000-sub+(sub===0||t[sub-1]===' '?500:0),hits:[...Array(Q.length).keys()].map(k=>k+sub)}}
  for(let k=0;k<t.length&&i<Q.length;k++){if(t[k]===Q[i]){hits.push(k);run++;score+=run*3+(k===0||t[k-1]===' '?8:0);i++}else run=0}
  return i===Q.length?{score,hits}:null}
 const mark=(text,hits)=>{if(!hits||!hits.length)return esc(text);const set=new Set(hits);return [...String(text)].map((c,k)=>set.has(k)?'<mark>'+esc(c)+'</mark>':esc(c)).join('')};
 const recentGet=k=>{try{return JSON.parse(localStorage.getItem('mam.dd.'+k)||'[]')}catch(e){return []}};
 const recentPut=(k,id)=>{try{const r=recentGet(k).filter(x=>x!==id);r.unshift(id);localStorage.setItem('mam.dd.'+k,JSON.stringify(r.slice(0,3)))}catch(e){}};

 function model(){
  const c=st.cfg,q=st.q.trim();let groups=c.groups||[{items:c.items||[]}];
  const all=groups.flatMap(g=>g.items);
  if(!q&&c.recentKey){const ids=recentGet(c.recentKey).filter(id=>all.some(x=>x.id===id));
   if(ids.length&&all.length>7){const rec=ids.map(id=>all.find(x=>x.id===id));groups=[{label:'Recent',items:rec,recent:true}].concat(groups.map(g=>({...g,items:g.items.filter(x=>!ids.includes(x.id))})))}}
  if(q){const scored=[];groups.forEach(g=>g.items.forEach(x=>{const m=fuzzy(x.label,q)||(x.desc&&fuzzy(x.desc,q)&&{score:1,hits:[]});if(m)scored.push({x,m})}));
   scored.sort((a,b)=>b.m.score-a.m.score);groups=scored.length?[{items:scored.map(s=>({...s.x,_hits:s.m.hits}))}]:[]}
  const flat=groups.flatMap(g=>g.items).filter(x=>!x.disabled);
  const exact=all.some(x=>norm(x.label)===norm(q));
  const create=c.onCreate&&q&&!exact?{id:'__create',label:'Add “'+q+'”',icon:'plus',_create:q}:null;
  if(create)flat.push(create);
  return {groups,flat,create,total:all.length};
 }
 function itemHtml(x,c){
  const on=st.sel.has(x.id),act=st.flat[st.i]&&st.flat[st.i].id===x.id;
  const pickable=c.multi||Array.isArray(c.selected);
  const conf=st.confirm===x.id;
  const lead=!pickable?'':c.multi?'<span class="dd-cb'+(on?' on':'')+'">'+(on?ico('check'):'')+'</span>':'<span class="dd-ck">'+(on?ico('check'):'')+'</span>';
  const vis=x.av?'<span class="u-av dd-av">'+esc(x.av)+'</span>':x.icon?ico(x.icon):'';
  return '<div class="dd-i'+(act?' act':'')+(conf?' conf':'')+(x.danger?' danger':'')+(x.disabled?' dis':'')+'" role="option" id="dd-'+esc(x.id)+'" data-dd="'+esc(x.id)+'" aria-selected="'+on+'"'+(x.disabled?' aria-disabled="true"':'')+'>'+
   (x.danger||x._create?'':lead)+vis+'<span class="dd-t"><span class="dd-l">'+(conf?esc(x.confirmLabel||'Press again to confirm'):mark(x.label,x._hits))+'</span>'+(conf&&x.confirmDesc?'<small>'+esc(x.confirmDesc)+'</small>':x.desc?'<small>'+esc(x.desc)+'</small>':'')+'</span>'+(x.hint?'<span class="dd-hint">'+esc(x.hint)+'</span>':'')+
   (x.count!=null?'<span class="dd-n">'+x.count+'</span>':'')+(x.kbd?'<kbd>'+x.kbd+'</kbd>':'')+(x.sub?ico('chevron-right'):'')+'</div>';
 }
 function paint(keepScroll){
  const c=st.cfg,m=model();st.flat=m.flat;if(st.i>=m.flat.length)st.i=m.flat.length-1;if(st.i<0&&m.flat.length)st.i=0;
  const showHead=(st.sheet||st.useFilter||c.multi||st.stack.length)&&(c.title||st.stack.length||st.sheet);
  const list=st.el.querySelector('.dd-list'),top=keepScroll&&list?list.scrollTop:0;
  st.el.innerHTML=(showHead?'<div class="dd-h">'+(st.stack.length?'<button class="dd-x" data-dd-back aria-label="Back">'+ico('chevron-left')+'</button>':'')+'<b>'+esc(c.title||'')+'</b>'+(c.multi&&st.sel.size?'<span class="dd-sc">'+st.sel.size+' selected</span>':'')+'<button class="dd-x" data-dd-close aria-label="Close">'+ico('x')+'</button></div>':'')+
   (c.head&&!st.stack.length?'<div class="dd-ctx">'+c.head+'</div>':'')+(st.useFilter?'<div class="dd-f">'+ico('search')+'<input class="dd-in" placeholder="'+esc(c.placeholder||'Filter')+'" value="'+esc(st.q)+'" aria-label="Filter" aria-controls="dd-list" aria-activedescendant="'+(m.flat[st.i]?'dd-'+esc(m.flat[st.i].id):'')+'"></div>':'')+
   '<div class="dd-list" id="dd-list" role="listbox"'+(c.multi?' aria-multiselectable="true"':'')+' tabindex="-1">'+
    (m.groups.length?m.groups.map((g,k)=>(k&&!g.label?'<div class="dd-sep"></div>':'')+(g.label?'<div class="dd-g">'+esc(g.label)+'</div>':'')+g.items.map(x=>itemHtml(x,c)).join('')).join(''):'<div class="dd-empty">'+ico('search-x')+'<span>Nothing matches “'+esc(st.q)+'”</span></div>')+
    (m.create?'<div class="dd-sep"></div>'+itemHtml(m.create,c):'')+
   '</div>'+
   (c.multi?'<div class="dd-foot"><button class="lk" data-dd-clear'+(st.sel.size?'':' disabled')+'>Clear</button><span class="sp"></span><button class="u-btn sm" data-dd-apply>'+(st.sel.size?'Apply · '+st.sel.size:'Apply')+'</button></div>':'');
  if(window.lucide)lucide.createIcons({attrs:{class:'ac-ico'},nameAttr:'data-lucide'});
  const nl=st.el.querySelector('.dd-list');if(nl){nl.scrollTop=top;const a=nl.querySelector('.act');if(a){const r=a.getBoundingClientRect(),lr=nl.getBoundingClientRect();if(r.bottom>lr.bottom)nl.scrollTop+=r.bottom-lr.bottom+4;else if(r.top<lr.top)nl.scrollTop-=lr.top-r.top+4}}
  const inp=st.el.querySelector('.dd-in');if(inp&&st.focusIn){inp.focus();inp.setSelectionRange(inp.value.length,inp.value.length)}else if(!inp)st.el.focus();
  if(!st.placed)place();
 }
 // adaptive placement
 function place(){
  const el=st.el,a=st.anchor.getBoundingClientRect(),vw=innerWidth,vh=innerHeight,gap=6,pad=8;
  if(st.sheet){el.classList.add('sheet');el.style.cssText='';st.placed=true;return}
  el.style.minWidth=Math.max(a.width,st.cfg.width||240)+'px';el.style.maxHeight='';el.style.left='0px';el.style.top='0px';
  const w=el.offsetWidth,hNat=el.scrollHeight,below=vh-a.bottom-gap-pad,above=a.top-gap-pad;
  const up=hNat>below&&above>below;const room=up?above:below;
  el.style.maxHeight=Math.min(hNat,room,520)+'px';
  let left=st.cfg.align==='end'?a.right-w:a.left;left=Math.max(pad,Math.min(left,vw-w-pad));
  const h=el.offsetHeight;const top=up?a.top-gap-h:a.bottom+gap;
  el.style.left=left+'px';el.style.top=top+'px';
  el.style.transformOrigin=(up?'bottom ':'top ')+(left+w/2<a.left+a.width/2?'right':'left');
  el.dataset.side=up?'top':'bottom';st.placed=true;
 }
 function open(anchor,cfg,opts={}){
  if(st&&st.anchor===anchor&&!opts.sub){close();return}
  if(st&&!opts.sub)close(true);
  const byKey=document.documentElement.dataset.input==='key';
  const sel=new Set(cfg.selected||[]);
  const total=(cfg.groups||[{items:cfg.items||[]}]).reduce((n,g)=>n+g.items.length,0);
  const useFilter=cfg.filter===true||(cfg.filter!==false&&total>7)||!!cfg.onCreate;
  if(opts.sub){st.stack.push({cfg:st.cfg,sel:st.sel,q:st.q,i:st.i});Object.assign(st,{cfg,sel,q:'',i:0,useFilter,placed:false,focusIn:useFilter});paint();return}
  const sheet=innerWidth<640;
  const el=document.createElement('div');el.className='dd'+(byKey||matchMedia('(prefers-reduced-motion: reduce)').matches?' still':'');el.tabIndex=-1;el.setAttribute('role','dialog');el.setAttribute('aria-label',cfg.title||'Menu');
  const scrim=sheet?Object.assign(document.createElement('div'),{className:'dd-scrim'}):null;
  (document.querySelector('.cl')||document.body).append(...[scrim,el].filter(Boolean));
  anchor.setAttribute('aria-expanded','true');
  st={anchor,cfg,el,scrim,sel,q:'',i:cfg.multi?-1:Math.max(0,0),useFilter,sheet,stack:[],placed:false,focusIn:useFilter,initial:[...sel].join('|')};
  if(!cfg.multi){const m=model();const k=m.flat.findIndex(x=>sel.has(x.id));st.i=k>=0?k:0}else st.i=0;
  paint();
  el.addEventListener('mousedown',e=>{if(e.target.closest('.dd-in'))return;e.preventDefault()});
  el.addEventListener('mousemove',e=>{const r=e.target.closest('[data-dd]');if(!r)return;const k=st.flat.findIndex(x=>x.id===r.dataset.dd);if(k>=0&&k!==st.i){st.i=k;st.el.querySelectorAll('.dd-i.act').forEach(n=>n.classList.remove('act'));r.classList.add('act')}});
  el.addEventListener('click',e=>{
   if(e.target.closest('[data-dd-close]'))return close();
   if(e.target.closest('[data-dd-back]'))return back();
   if(e.target.closest('[data-dd-clear]')){st.sel.clear();paint(true);return}
   if(e.target.closest('[data-dd-apply]'))return apply();
   const r=e.target.closest('[data-dd]');if(r){const k=st.flat.findIndex(x=>x.id===r.dataset.dd);if(k>=0){st.i=k;pick()}}
  });
  el.addEventListener('input',e=>{if(e.target.classList.contains('dd-in')){st.q=e.target.value;st.i=0;st.focusIn=true;paint()}});
  scrim&&scrim.addEventListener('click',()=>close());
  setTimeout(()=>{document.addEventListener('mousedown',outside,true);addEventListener('resize',onResize);document.addEventListener('scroll',onScroll,true)});
 }
 const outside=e=>{if(st&&!st.el.contains(e.target)&&!st.anchor.contains(e.target)&&!(st.scrim&&st.scrim.contains(e.target)))close()};
 const onResize=()=>{if(!st)return;const s=innerWidth<640;if(s!==st.sheet){st.sheet=s;st.el.classList.toggle('sheet',s)}st.placed=false;place()};
 const onScroll=e=>{if(st&&!st.el.contains(e.target)){st.placed=false;place()}};
 function pick(){
  const x=st.flat[st.i];if(!x||x.disabled)return;
  if(x._create){const c=st.cfg;close();c.onCreate(x._create);return}
  if(x.confirm&&st.confirm!==x.id){st.confirm=x.id;paint(true);return}
  if(x.sub){open(st.anchor,{...x.sub,title:x.sub.title||x.label},{sub:true});return}
  if(st.cfg.multi){st.sel.has(x.id)?st.sel.delete(x.id):st.sel.add(x.id);paint(true);return}
  const c=st.cfg;if(c.recentKey)recentPut(c.recentKey,x.id);close();c.onPick&&c.onPick(x.id,x);
 }
 function apply(){const c=st.cfg,ids=[...st.sel];if(c.recentKey&&ids[0])recentPut(c.recentKey,ids[0]);close();c.onPick&&c.onPick(ids)}
 function back(){if(!st.stack.length)return close();Object.assign(st,st.stack.pop(),{placed:false});st.useFilter=st.cfg.filter===true;st.focusIn=st.useFilter;paint()}
 function close(silent){if(!st)return;const {el,scrim,anchor}=st;el.remove();scrim&&scrim.remove();anchor.setAttribute('aria-expanded','false');
  document.removeEventListener('mousedown',outside,true);removeEventListener('resize',onResize);document.removeEventListener('scroll',onScroll,true);
  st=null;if(!silent&&document.body.contains(anchor))anchor.focus({preventScroll:true})}
 document.addEventListener('keydown',e=>{
  if(!st)return;const k=e.key,inF=e.target.classList&&e.target.classList.contains('dd-in');
  const mv=d=>{e.preventDefault();e.stopImmediatePropagation();const n=st.flat.length;if(!n)return;st.confirm=null;st.i=d==='home'?0:d==='end'?n-1:(st.i+d+n)%n;st.focusIn=inF;paint(true)};
  if(k==='ArrowDown')return mv(1);if(k==='ArrowUp')return mv(-1);
  if(k==='Home'&&!inF)return mv('home');if(k==='End'&&!inF)return mv('end');
  if(k==='Enter'){e.preventDefault();e.stopImmediatePropagation();if(st.cfg.multi&&(e.metaKey||e.ctrlKey))return apply();st.focusIn=inF;return pick()}
  if(k===' '&&st.cfg.multi&&!inF){e.preventDefault();e.stopImmediatePropagation();return pick()}
  if(k==='ArrowRight'&&!inF){const x=st.flat[st.i];if(x&&x.sub){e.preventDefault();e.stopImmediatePropagation();return pick()}}
  if((k==='ArrowLeft'&&!inF)||(k==='Backspace'&&inF&&!st.q&&st.stack.length)){if(st.stack.length){e.preventDefault();e.stopImmediatePropagation();return back()}}
  if(k==='Escape'){e.preventDefault();e.stopImmediatePropagation();if(inF&&st.q){st.q='';st.focusIn=true;return paint()}return st.stack.length?back():close()}
  if(k==='Tab'){close(true);return}
  if(k.length===1&&!inF&&!e.metaKey&&!e.ctrlKey){const acc=st.flat.findIndex(x=>x.kbd&&x.kbd.toLowerCase()===k.toLowerCase());if(acc>=0){e.preventDefault();e.stopImmediatePropagation();st.i=acc;return pick()}}
  if(k.length===1&&!inF&&!e.metaKey&&!e.ctrlKey){e.stopImmediatePropagation();
   if(st.useFilter){e.preventDefault();st.q+=k;st.focusIn=true;st.i=0;paint();return}
   const j=st.flat.findIndex((x,n)=>n>st.i&&norm(x.label).startsWith(norm(k)));const j0=j>=0?j:st.flat.findIndex(x=>norm(x.label).startsWith(norm(k)));if(j0>=0){e.preventDefault();st.i=j0;paint(true)}}
 },true);
 return {open,close,get isOpen(){return !!st}};
})();
