/* ── Brief side panel + full record page (NGG: the drawer is a glance — who, three numbers, the facts, the guardian,
   who can collect, one note — and "Open full record" is its own page with the record's parts as tabs).
   On Students and Applications the panel's expand button opens the full record. ── */
const g2=(g,cls)=>{ // one group as a clean card (page) or a flat section (panel)
 let h='<section class="'+cls+'"><div class="g2-h"><b>'+esc(g.h)+'</b>'+(g.action?'<button class="lk sm" data-gact="'+esc(g.h)+'" aria-haspopup="dialog">'+ic(g.action==='Edit'?'pencil':g.action==='Change'?'repeat':'pen-line')+esc(g.action)+'</button>':'')+'</div>'+(g.sub?'<p class="g2-sub">'+esc(g.sub)+'</p>':'');
 if(g.bars)h+='<div class="mb2">'+g.bars.map(b=>'<div><span>'+esc(b[0])+'</span><span class="meter wide"><i style="width:'+b[1]+'%"></i></span><b>'+b[1]+'%</b></div>').join('')+'</div>';
 if(g.quote)h+='<p class="g2-q">'+esc(g.quote)+'</p>';
 if(g.rows)h+='<dl class="g2-kv">'+g.rows.map(f=>'<div><dt>'+esc(f[0])+'</dt><dd>'+esc(f[1])+'</dd></div>').join('')+'</dl>';
 if(g.list)h+='<ul class="g2-l">'+g.list.map(x=>'<li class="'+(x.tone||'')+'">'+ic(x.i||'dot')+'<span><b>'+esc(x.t)+'</b>'+(x.s?'<small>'+esc(x.s)+'</small>':'')+'</span>'+(x.go?'<button class="g2-go">'+esc(x.go)+'</button>':'')+'</li>').join('')+'</ul>';
 if(g.table)h+='<div class="g2-t"><table><thead><tr>'+g.table.cols.map(c=>'<th>'+esc(c)+'</th>').join('')+'</tr></thead><tbody>'+g.table.rows.map(r=>'<tr>'+r.map(c=>'<td>'+(String(c).startsWith('<')?c:esc(c))+'</td>').join('')+'</tr>').join('')+'</tbody></table></div>';
 if(g.thread)h+='<ol class="thread th-list">'+g.thread.map(m=>'<li class="msg'+(m.mine?' mine':'')+'"><span class="u-av mav">'+ini(m.mine?ME.name:m.who)+'</span><div class="mb"><div class="meta"><b>'+esc(m.who)+'</b><span>'+ago(m.at)+' ago</span></div><p>'+esc(m.body)+'</p></div></li>').join('')+'</ol>';
 return h+'</section>'};

/* the brief panel */
function briefPanel(b,page){
 const enter=S.enter;S.enter=false;
 return '<aside class="panel brief'+(enter?' enter':'')+'" aria-label="'+esc(b.title)+'"><div class="pn-b">'+
  '<header class="bf-top"><span class="u-av bf-av">'+ini(b.title)+'</span><div class="bf-tt"><h2>'+esc(b.title)+'</h2><p>'+esc(b.sub)+'</p></div>'+
  (b.fullLabel?'<button class="ap-btn" data-fullrec title="'+esc(b.fullLabel)+'" aria-label="'+esc(b.fullLabel)+'">'+ic('maximize-2')+'</button>':'')+'<button class="ap-btn" data-crec-close aria-label="Close">'+ic('x')+'</button></header>'+
  '<div class="bf-pills">'+b.pills.filter(Boolean).join('')+'</div>'+
  (b.stats?'<div class="bf-stats">'+b.stats.map(s=>'<div><b class="'+(s[2]||'')+'">'+esc(s[1])+'</b><small>'+esc(s[0])+'</small></div>').join('')+'</div>':'')+
  (b.alert?'<p class="bf-alert '+b.alert[0]+'">'+ic(b.alert[0]==='bad'?'triangle-alert':'info')+'<span>'+esc(b.alert[1])+(b.more?' <button class="bf-more" data-fullrec>'+esc(b.more)+'</button>':'')+'</span></p>':'')+
  (b.extra||'')+
  b.sections.map(s=>g2(s,'bf-sec')).join('')+
  (b.fullLabel?'<button class="bf-open" data-fullrec>'+ic('panel-top-open')+'<span>'+esc(b.fullLabel)+'</span><kbd>⏎</kbd></button>':'')+
  '</div><footer class="pn-f"><div class="pn-row dec">'+b.actions.slice(0,2).map(a=>'<button class="u-btn'+(a[2]?'':a[3]==='d'?' d':' t')+'" data-cact="'+esc(a[0])+'">'+ic(a[1])+esc(a[0])+'</button>').join('')+
  (b.actions.length>2?'<button class="ap-btn more" data-ddo="cmore" aria-haspopup="menu" aria-expanded="false" aria-label="More actions">'+ic('ellipsis')+'</button>':'')+'</div></footer></aside>';
}

/* briefs */
COLL.members.brief=r=>{const f=famById(r.fam),p=COLL.members.panel(r),k=clsById(r.classes[0]);
 return {title:r.name,sub:r.no+' · '+f.centre,fullLabel:'Open full record',
  pills:[dot(...LIVE_ST[r.status]).replace('<span class="sd','<span class="pill'),dot(...RATING[r.rating]).replace('<span class="sd','<span class="pill')],
  stats:[['Attendance',r.att+'%',r.att<75?'bad':''],['Balance',r.owed?naira(r.owed):'Paid up',r.owed?'bad':''],['Grade',r.grade]],
  alert:p.notes[0]||null,more:p.notes.length>1?'+'+(p.notes.length-1)+' more':'',
  sections:[{h:'Details',rows:[['Classes',r.classes.map(c=>clsById(c).name).join(', ')],['Teacher',r.teacher],['Next class',k.day+' '+String(k.hour).padStart(2,'0')+':00 · '+k.room],['Programme',r.prog],['School',r.school],['Joined',new Date(r.joined).toLocaleDateString('en-GB',{day:'numeric',month:'short',year:'numeric'})]]},
   {h:'Parent or guardian',rows:[['Name',f.guardian],['Phone',mask(f.phone)],['Access',r.scope==='full'?'Full · pays the bills':'Billing only']]},
   {h:'Who can collect',rows:r.collect.map(c=>{const x=c.split(': ');return x.length>1?[x[1],x[0]]:[c,'Parent']})},
   ...(r.notes?[{h:'Staff notes',quote:r.notes}]:[])],
  actions:p.actions}};
COLL.applications.brief=r=>{const p=COLL.applications.panel(r),it=readiness(r),live=it.filter(i=>i.st!=='na'),ok=live.filter(i=>i.st==='ok').length,todo=it.filter(i=>i.st==='todo'||i.st==='wait'),steps=STEPS[r.kind],cur=steps.findIndex(s=>s[0]===r.stage);
 return {title:r.name,sub:r.ref+' · '+KINDS[r.kind]+' · '+(r.mode==='Online'?'Online':r.centre),fullLabel:'Open full application',
  pills:[dot(stageTone(r),stageLabel(r)).replace('<span class="sd','<span class="pill'),r.bursary?'<span class="pill"><i data-lucide="heart-handshake"></i>Bursary '+r.bursary.pct+'%</span>':''],
  stats:[['Ready',ok+' of '+live.length,todo.some(i=>i.st==='todo')?'bad':''],['In stage',daysAgo(r.stageAt),overdue(r)?'bad':''],['Step',r.stage==='closed'?'Closed':(cur+1)+' of '+steps.length]],
  alert:p.notes.find(n=>n[0]==='bad')||p.notes[0]||null,more:p.notes.length>1?'+'+(p.notes.length-1)+' more':'',
  sections:[...(todo.length?[{h:'Still to do',list:todo.map(i=>({i:i.st==='todo'?'circle-alert':'clock',t:i.l,s:i.d,tone:i.st==='todo'?'bad':'',go:i.fix}))}]:[]),
   {h:'Applicant',rows:[['Age',r.age+' · '+new Date(r.dob).toLocaleDateString('en-GB',{day:'numeric',month:'short',year:'numeric'})],['Music',r.inst.join(', ')+' · '+r.level],['Programme',r.prog+' · '+r.mode],['School',r.school+' · '+r.cls],['Applied',D.fd(r.applied)]]},
   {h:'Parent or guardian',rows:[['Name',r.p1[0]+' ('+r.p1[1].toLowerCase()+')'],['Phone',mask(r.p1[2])],['Email',r.p1[3]]]},
   {h:'In their own words',quote:r.why}],
  actions:p.actions}};

/* the full record page */
function fullRecord(page,r){
 const c=COLL[page],p=c.panel(r),s=cs(page);const tab=p.tabs.some(t=>t[0]===s.rtab)?s.rtab:p.tabs[0][0];
 const groups=p.body(tab),back={members:'All students',applications:'All applications',classes:'All classes'}[page]||'Back';
 const wide=g=>g.table||g.thread||g.bars||g.quote&&g.quote.length>140;
 const body='<div class="fr">'+
  '<div class="fr-bar"><button class="lk" data-frback>'+ic('arrow-left')+back+'</button><span class="sp"></span><span class="fr-nav"><button class="ap-btn sm" data-frstep="-1" aria-label="Previous" title="Previous · K">'+ic('chevron-up')+'</button><button class="ap-btn sm" data-frstep="1" aria-label="Next" title="Next · J">'+ic('chevron-down')+'</button></span></div>'+
  '<header class="fr-h"><span class="u-av fr-av">'+ini(p.title)+'</span><div class="fr-tt"><h1>'+esc(p.title)+'</h1><p>'+esc(p.sub)+'</p><div class="fr-pills">'+p.pills.filter(Boolean).map(x=>x.replace('<span class="sd','<span class="pill')).join('')+'</div></div>'+
  '<div class="fr-act">'+p.actions.slice(0,2).map(a=>'<button class="u-btn sm'+(a[2]?'':a[3]==='d'?' d':' s')+'" data-cact="'+esc(a[0])+'">'+ic(a[1])+esc(a[0])+'</button>').join('')+(p.actions.length>2?'<button class="ap-btn more" data-ddo="cmore" aria-haspopup="menu" aria-expanded="false" aria-label="More actions">'+ic('ellipsis')+'</button>':'')+'</div></header>'+
  (p.stepper?'<div class="fr-stp stp"><ol>'+p.stepper.steps.map(x=>'<li class="'+x.st+'"><i></i><span>'+esc(x.l)+'</span></li>').join('')+'</ol>'+(p.stepper.sla?'<p class="'+(/Past/.test(p.stepper.sla)?'bad':'')+'">'+esc(p.stepper.sla)+'</p>':'')+'</div>':'')+
  (p.kpis?'<div class="fr-kpis">'+p.kpis.map(k=>'<div class="stat"><small>'+esc(k[0])+'</small><b class="'+k[2]+'">'+esc(k[1])+'</b></div>').join('')+'</div>':'')+
  ((p.notes||[]).length?'<div class="fr-notes">'+p.notes.map(n=>'<p class="bf-alert '+n[0]+'">'+ic(n[0]==='bad'?'triangle-alert':n[0]==='info'?'heart-pulse':'info')+'<span>'+esc(n[1])+'</span></p>').join('')+'</div>':'')+
  '<nav class="tabs fr-tabs" role="tablist" aria-label="Part of the record">'+'<span class="fr-who" aria-hidden="true"><span class="u-av">'+ini(p.title)+'</span>'+esc(p.title)+'</span>'+p.tabs.map(t=>'<a class="tab'+(t[0]===tab?' on':'')+'" role="tab" aria-selected="'+(t[0]===tab)+'" href="javascript:void 0" data-rtab="'+t[0]+'">'+esc(t[1])+'</a>').join('')+'</nav>'+
  '<div class="fr-grid">'+groups.map(g=>g2(g,'card fr-card'+(wide(g)||groups.length===1?' wide':''))).join('')+'</div></div>';
 shell(location.hash.slice(1).split('/')[0],(c.area===c.title?[c.title]:[c.area,c.title]).concat([p.title]),body);
}

/* routing: #members/<id> and #admissions/<id> open the full record */
const collection0=collection;
collection=function(page){const [area,sub]=location.hash.slice(1).split('/');const c=COLL[page];
 if(sub&&c.brief){const r=c.rows().find(x=>x.id===sub);if(r){cs(page).sel=r.id;return fullRecord(page,r)}}
 return collection0(page)};
const recPanelB=recPanel;
recPanel=function(p,page){const c=COLL[page];if(c&&c.brief){const r=c.rows().find(x=>x.id===cs(page).sel);if(r)return briefPanel(c.brief(r),page)}return recPanelB(p,page)};
const openFull=()=>{const page=curColl();const s=cs(page);if(!s.sel)return;S.full=false;location.hash=location.hash.slice(1).split('/')[0]+'/'+s.sel};
document.addEventListener('click',e=>{
 if(e.target.closest('[data-fullrec]')){e.preventDefault();e.stopPropagation();openFull();return}
 if(e.target.closest('[data-frback]')){e.preventDefault();e.stopPropagation();location.hash=location.hash.slice(1).split('/')[0];return}
 const st=e.target.closest('[data-frstep]');if(st){e.preventDefault();e.stopPropagation();const page=curColl(),rows=COLL[page].rows(),i=rows.findIndex(x=>x.id===cs(page).sel),n=rows[Math.max(0,Math.min(rows.length-1,i+(+st.dataset.frstep)))];location.hash=location.hash.slice(1).split('/')[0]+'/'+n.id;return}
},true);
document.addEventListener('keydown',e=>{const page=curColl();if(!page||!COLL[page].brief||/INPUT|TEXTAREA/.test(document.activeElement.tagName)||Dd.isOpen)return;const sub=location.hash.slice(1).split('/')[1];
 if(sub){if(e.key==='Escape'||e.key==='Backspace'){e.preventDefault();e.stopImmediatePropagation();location.hash=location.hash.slice(1).split('/')[0];return}
  if(e.key==='j'||e.key==='k'){e.preventDefault();e.stopImmediatePropagation();document.querySelector('[data-frstep="'+(e.key==='j'?1:-1)+'"]')?.click();return}}
 else if(e.key==='Enter'&&cs(page).sel&&!e.target.closest('button,a')){e.preventDefault();e.stopImmediatePropagation();openFull()}
},true);

/* keep the reading position when switching parts; mark the tab bar when it is stuck */
let frY=0;
const markStuck=()=>{const sc=$('.scroll'),bar=$('.fr-tabs');if(!sc||!bar)return;bar.classList.toggle('stuck',sc.scrollTop>0&&bar.getBoundingClientRect().top<=sc.getBoundingClientRect().top+1)};
document.addEventListener('scroll',e=>{if(e.target.classList&&e.target.classList.contains('scroll')){frY=e.target.scrollTop;markStuck()}},true);
document.addEventListener('click',e=>{if(!e.target.closest('.fr-tabs [data-rtab]'))return;const y=frY;
 requestAnimationFrame(()=>{const sc=$('.scroll'),bar=$('.fr-tabs');if(sc&&bar){const stuckAt=bar.offsetTop-(sc.getBoundingClientRect().top-sc.firstElementChild.getBoundingClientRect().top)-sc.scrollTop;sc.scrollTop=Math.min(y,Math.max(0,bar.getBoundingClientRect().top-sc.getBoundingClientRect().top+sc.scrollTop));markStuck()}})},true);

/* every other list uses the same brief panel: groups become flat sections, the first note the one alert */
const recPanelC=recPanel;
recPanel=function(p,page){const c=COLL[page];if(c&&c.brief)return recPanelC(p,page);
 const norm=g=>Array.isArray(g)?{h:g[0],rows:g[1]}:g;
 const notes=(p.notes||[]).concat(p.note?[p.note]:[]);
 return briefPanel({title:p.title,sub:p.sub,fullLabel:null,pills:(p.pills||[]).filter(Boolean).map(x=>x.replace('<span class="sd','<span class="pill')),alert:notes[0]||null,more:notes.length>1?'+'+(notes.length-1)+' more':'',sections:(p.groups||[]).map(norm),actions:p.actions||[]},page)};
