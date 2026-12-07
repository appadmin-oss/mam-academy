/* ── UX pass:
   · Home is live: real money and attendance figures, every queue in the console as a tile with its count, and
     today's (or the next) teaching day with what's wrong with it.
   · Create opens a real menu of the things people start most.
   · The bell opens notifications built from the records (and can be marked read).
   · Ask answers questions from the records ("who owes the most?", "which registers are missing?") and
     says where each answer came from.
   · Responsive: under 1200px the record panel floats over the list; under 1100px the sidebar folds to icons;
     under 760px the sidebar becomes a menu, lists become cards, and the panel becomes a full-screen sheet. ── */
const owedNGN=()=>D.inv.filter(v=>(v.cur||'NGN')==='NGN'&&['due','overdue'].includes(v.status)).reduce((n,v)=>n+v.amount,0);
const owedUSD=()=>D.inv.filter(v=>v.cur==='USD'&&['due','overdue'].includes(v.status)).reduce((n,v)=>n+v.amount,0);
let QUEUES=()=>[
 ['Inbox','inbox','inbox',items.length,items.filter(i=>slaOf(i)==='bad').length+' past their promise'],
 ['Applications to move','admissions','user-plus',R.A.filter(a=>!['enrolled','closed'].includes(a.stage)).length,'Oldest '+daysAgo(R.A.filter(a=>!['enrolled','closed'].includes(a.stage)).sort((a,b)=>a.applied-b.applied)[0]?.applied||NOW)],
 ['Fee queries','queries','message-circle-question',QUERIES.filter(q=>q.st==='open').length,'Reminders stopped'],
 ['Payments to check','payments','landmark',PAY.filter(t=>['claim','inbox','unmatched','second'].includes(payState(t))).length,'Claims, matches, second checks'],
 ['Reports to ratify','reportsq','stamp',TREP.filter(r=>['submitted','moderating'].includes(r.st)).length,'Release 14 Dec'],
 ['Registers missing','attendance','clipboard-x',ATT_ROWS().filter(x=>x.kind==='reg'&&!x.taken).length,'Teachers have 24 h'],
 ['Safeguarding','safeguarding','shield-alert',caseRows().filter(c=>c.st==='open').length,'Open cases'],
 ['Community','spaces','messages-square',POSTS.filter(p=>p.st==='waiting'||p.st==='reported').length,'Posts to review']];
overview=function(){const late=items.filter(i=>slaOf(i)==='bad').length,on=owedNGN(),ou=owedUSD(),billed=D.inv.filter(v=>(v.cur||'NGN')==='NGN'&&v.status!=='draft'&&v.status!=='void').reduce((n,v)=>n+v.amount,0),paid=D.inv.filter(v=>(v.cur||'NGN')==='NGN'&&v.status==='paid').reduce((n,v)=>n+v.amount,0);
 const cls=D.classes.filter(c=>c.n>0),att=Math.round(cls.reduce((n,c)=>n+c.att*c.n,0)/cls.reduce((n,c)=>n+c.n,0)),over60=D.inv.filter(v=>v.status==='overdue'&&(NOW-v.due)>60*864e5).length;
 const day=sessionsOf(0).filter(s=>s.day===5).length?0:1,ss=sessionsOf(day).filter(s=>s.day===5).sort((a,b)=>a.hour-b.hour),issues=ss.filter(s=>problems(s).some(p=>p[0]==='bad'));
 const h=NOW.getHours(),greet=h<12?'Good morning':h<17?'Good afternoon':'Good evening';
 shell('overview',['Home'],'<div class="pg">'+head(greet+', '+ME.first,'<a class="lk" href="#reports">'+ic('chart-no-axes-column')+'Reports</a><button class="u-btn sm" data-ddo="create" aria-haspopup="menu">'+ic('plus')+'Create</button>')+
  '<div class="stats">'+[['Owed',naira(on)+(ou?' + $'+ou:''),over60?pl(over60,'invoice')+' over 60 days':'Nothing over 60 days',over60?'bad':'','invoices'],['Collected this term',naira(paid),Math.round(100*paid/Math.max(1,billed))+'% of '+naira(billed),'','reports'],['Attendance',att+'%','This term · target 90%',att>=90?'ok':'','attendance'],['Inbox',String(items.length),late?late+' past their promise':'All within their promise',late?'bad':'','inbox']].map(k=>'<a class="stat stat-a" href="#'+k[4]+'"><small>'+k[0]+'</small><b>'+k[1]+'</b><span class="'+k[3]+'">'+k[2]+'</span></a>').join('')+'</div>'+
  '<section class="card"><div class="ch"><b>Queues</b><span>Everything waiting on the office</span></div><div class="qg">'+QUEUES().map(q=>'<a class="qt'+(q[3]?'':' zero')+'" href="#'+q[1]+'">'+ic(q[2])+'<span><b>'+q[3]+'</b><small>'+esc(q[0])+'</small><em>'+esc(q[3]?q[4]:'Nothing waiting')+'</em></span></a>').join('')+'</div></section>'+
  '<section class="card"><div class="ch"><b>'+(day?'Next Saturday':'Today')+'</b><span>'+D.fd(dayDate(day,5))+' · '+pl(ss.length,'class')+' · '+ss.reduce((n,s)=>n+s.cls.n,0)+' students</span><span class="sp"></span>'+(issues.length?'<span class="u-tag bad">'+pl(issues.length,'class needs','classes need')+' you</span>':'<span class="u-tag">All set</span>')+'<a class="lk" href="#timetable">Timetable '+ic('arrow-right')+'</a></div><div class="dstrip">'+ss.map(s=>{const p=problems(s),bad=p.find(x=>x[0]==='bad');return '<a class="ds'+(bad?' bad':'')+'" href="#timetable" data-ttgo="'+s.id+'"><b>'+hh(s.hour)+'</b><span>'+esc(s.cls.name)+'</span><small>'+(bad?esc(bad[1].split(' · ')[0]):esc(s.room)+' · '+s.cls.n+'/'+s.cls.cap)+'</small></a>'}).join('')+'</div></section>'+
  '<section class="card"><div class="ch"><b>Needs you</b><span>Most urgent first</span><span class="sp"></span><a class="lk" href="#inbox">Open inbox '+ic('arrow-right')+'</a></div>'+table(visible().slice(0,5),true)+'</section></div>')};
document.addEventListener('click',e=>{const a=e.target.closest('[data-ttgo]');if(a){cs('timetable').sel=a.dataset.ttgo}},true);

/* Create menu */
const goAndClick=(hash,sel)=>{location.hash=hash;setTimeout(()=>document.querySelector(sel)?.click(),80)};
MENUS.create=()=>({title:'Create',width:300,groups:[{label:'People',items:[{id:'app',label:'Application',desc:'For a family who called or walked in',icon:'user-plus'},{id:'invite',label:'Team member',desc:'Invite someone to the console',icon:'id-card'}]},{label:'Teaching',items:[{id:'class',label:'Class',desc:'Adds it to the timetable',icon:'music'},{id:'event',label:'Recital or event',icon:'ticket'}]},{label:'Money',items:[{id:'pay',label:'Payment',desc:'Cash, cheque or POS at the desk',icon:'banknote'},{id:'code',label:'Discount code',icon:'ticket-percent'}]},{label:'Safety',items:[{id:'concern',label:'Safeguarding concern',desc:'Goes to Ngozi Obi',icon:'shield-alert'},{id:'incident',label:'Incident',desc:'An accident or first aid',icon:'siren'}]}],
 onPick:id=>({app:()=>goAndClick('admissions','[data-newapp],.ph-a .u-btn'),invite:()=>goAndClick('settings/team','[data-set=invite]'),class:()=>goAndClick('timetable','[data-ttnew]'),event:()=>goAndClick('recitals','[data-recnew]'),pay:()=>goAndClick('payments','[data-payrec]'),code:()=>goAndClick('prices','[data-newcode]'),concern:()=>goAndClick('safeguarding','[data-sgnew]'),incident:()=>goAndClick('incidents','[data-incnew]')})[id]()});

/* Notifications */
const NREAD=new Set();
const NOTES_ALL=()=>[].concat(
 items.filter(i=>i.urgent).map(i=>({id:'n-'+i.id,i:'shield-alert',t:i.title,s:i.who+' · '+i.kind,go:()=>{location.hash='inbox';S.sel=i.id;setTimeout(()=>openItem(i.id),0)},bad:1})),
 PAY.filter(t=>t.st==='claim').map(t=>({id:'n-'+t.id,i:'landmark',t:naira(t.amt)+' transfer reported',s:t.from.replace(' (reported)','')+' · check the slip',go:()=>{cs('payments').sel=t.id;location.hash='payments'}})),
 QUERIES.filter(q=>q.st==='open').map(q=>({id:'n-'+q.id,i:'message-circle-question',t:'Fee query from '+famById(q.fam).guardian,s:q.inv,go:()=>{cs('queries').sel=q.id;location.hash='queries'}})),
 TREP.filter(r=>r.appeal&&r.appeal.st==='open').map(r=>({id:'n-ap-'+r.id,i:'scale',t:'Report appeal · '+r.stu,s:'From '+r.appeal.by,go:()=>{cs('reportsq').sel=r.id;location.hash='reportsq'}})),
 POSTS.filter(p=>p.st==='reported').map(p=>({id:'n-'+p.id,i:'flag',t:'Post reported in '+p.space,s:'Review it',go:()=>{cs('spaces').sel=p.id;location.hash='spaces'}})),
 BREACHES.filter(b=>!b.ndpc).map(b=>({id:'n-'+b.id,i:'shield-alert',t:'Data breach: '+(72-Math.round((NOW-b.at)/36e5))+' h to decide on telling the NDPC',s:b.what,go:()=>{cs('data').sel=b.id;location.hash='data'},bad:1})));
const unreadN=()=>NOTES_ALL().filter(n=>!NREAD.has(n.id)).length;
MENUS.notes=()=>{const L=NOTES_ALL();return {title:'Notifications',width:380,items:L.length?[{id:'__all',label:'Mark all as read',icon:'check-check'}].concat(L.map(n=>({id:n.id,label:n.t,desc:(NREAD.has(n.id)?'':'New · ')+n.s,icon:n.i}))):[{id:'none',label:'You’re all caught up',icon:'circle-check'}],onPick:id=>{if(id==='__all'||id==='none'){L.forEach(n=>NREAD.add(n.id));return render()}const n=L.find(x=>x.id===id);NREAD.add(id);n&&n.go()}}};
const shellUX=shell;shell=function(page,crumbs,inner){shellUX(page,crumbs,inner);const b=document.querySelector('.bar .bar-ico.bd');if(b&&!portalOf()){b.setAttribute('data-ddo','notes');b.setAttribute('aria-haspopup','menu');const n=unreadN();const d=b.querySelector('.dot');if(d)d.hidden=!n;b.setAttribute('aria-label',n?n+' unread notifications':'Notifications')}
 const bar=document.querySelector('.bar');if(bar&&!bar.querySelector('.menu-btn'))bar.insertAdjacentHTML('afterbegin','<button class="menu-btn bar-ico" aria-label="Open the menu" data-menu>'+ic('menu')+'</button>');
 if(window.lucide)lucide.createIcons({attrs:{class:'ac-ico'}})};
document.addEventListener('click',e=>{if(e.target.closest('[data-menu]')){e.preventDefault();document.querySelector('.cl .app')?.classList.toggle('menu-open');return}if(e.target.closest('.cl .app.menu-open .cf a, .menu-scrim'))document.querySelector('.cl .app')?.classList.remove('menu-open')},true);

/* Ask: answers from the records */
const ASK={open:false,log:[]};
const ASKS=[
 [/owe|owing|debt|balance/i,'Who owes the most?',()=>{const L=D.fams.filter(f=>owedOf(f.id)>0).sort((a,b)=>owedOf(b.id)-owedOf(a.id)).slice(0,5);return {t:L.length?L.map(f=>f.name+' · '+(f.centre==='MAM Online'?'$':'₦')+owedOf(f.id).toLocaleString()).join('\n'):'Nobody owes anything.',src:'Invoices',go:'invoices'}}],
 [/register|attendance (is )?missing|not taken/i,'Which registers are missing?',()=>{const L=ATT_ROWS().filter(x=>x.kind==='reg'&&!x.taken);return {t:L.length?L.map(x=>x.s.cls.name+' · '+D.fd(x.s.date)+' · '+x.s.teacher).join('\n'):'Every register is taken.',src:'Attendance',go:'attendance'}}],
 [/missed|absen|follow/i,'Who has missed classes?',()=>{const L=ATT_ROWS().filter(x=>x.kind==='fu');return {t:L.length?L.map(x=>x.stu.name+' · '+x.n+' in a row · '+x.stu.att+'% this term').join('\n'):'Nobody has missed two in a row.',src:'Attendance · Follow up',go:'attendance'}}],
 [/today|need(s)? me|urgent|first/i,'What needs me today?',()=>{const Q=QUEUES().filter(q=>q[3]);return {t:Q.map(q=>q[0]+': '+q[3]).join('\n'),src:'Every queue',go:'overview'}}],
 [/clash|timetable|cover/i,'Any timetable problems this week?',()=>{const L=sessionsOf(0).filter(s=>problems(s).some(p=>p[0]==='bad'));return {t:L.length?L.map(s=>s.cls.name+' · '+DAYS[s.day]+' '+hh(s.hour)+' · '+problems(s).find(p=>p[0]==='bad')[1]).join('\n'):'No clashes or gaps this week.',src:'Timetable',go:'timetable'}}],
 [/vett|clear|police/i,'Who isn’t cleared to teach?',()=>{const L=D.staff.filter(t=>!cleared(t));return {t:L.length?L.map(t=>t.name+' · '+(CHECKS[t.id].police==='—'?'no police check':'check expired')).join('\n'):'Everyone is cleared.',src:'Vetting',go:'vetting'}}]];
function askAnswer(q){const m=ASKS.find(a=>a[0].test(q));if(m)return Object.assign({q},m[2]());const hits=kIndex().filter(x=>q.toLowerCase().split(/\s+/).filter(w=>w.length>2).every(w=>x.kw.includes(w))).slice(0,5);return {q,t:hits.length?'I found:\n'+hits.map(h=>h.group+' · '+h.label+(h.sub?' · '+h.sub:'')).join('\n'):'I couldn’t answer that from the records. Try “who owes the most?” or a name.',src:hits.length?'Search':'',hits}}
function askRender(){let el=document.getElementById('askp');if(!ASK.open){el&&el.remove();return}if(!el){el=document.createElement('div');el.id='askp';el.className='cl';document.body.appendChild(el)}
 el.innerHTML='<div class="ask-scrim" data-askx></div><aside class="ask" role="dialog" aria-label="Ask"><header><b>'+ic('ask')+'Ask</b><small>Answers come from your records, worked out just now.</small><button class="ap-btn" data-askx aria-label="Close">'+ic('x')+'</button></header><div class="ask-log">'+(ASK.log.length?ASK.log.map(a=>'<div class="ask-q">'+esc(a.q)+'</div><div class="ask-a"><pre>'+esc(a.t)+'</pre>'+(a.src?'<small>From: '+esc(a.src)+(a.go?' · <a href="#'+a.go+'" data-askx>Open</a>':'')+'</small>':'')+'</div>').join(''):'<p class="ask-hint">Try one of these:</p>')+'<div class="ask-sug">'+ASKS.map(a=>'<button data-asks="'+esc(a[1])+'">'+esc(a[1])+'</button>').join('')+'</div></div><form class="ask-f" data-askf><div class="ask-box"><textarea id="askin" rows="1" placeholder="Ask about students, money, classes…" autocomplete="off" aria-label="Your question"></textarea><button class="ask-send" type="submit" aria-label="Send">'+ic('arrow-up')+'</button></div><small class="ask-hint">Enter to send · Shift+Enter for a new line</small></form></aside>';
 if(window.lucide)lucide.createIcons({attrs:{class:'ac-ico'}});const lg=el.querySelector('.ask-log');lg.scrollTop=lg.scrollHeight;el.querySelector('#askin').focus()}
document.addEventListener('click',e=>{if(e.target.closest('#openAsk')){e.preventDefault();e.stopImmediatePropagation();ASK.open=true;return askRender()}const x=e.target.closest('[data-askx]');if(x&&document.getElementById('askp')){ASK.open=false;askRender();return}const s=e.target.closest('[data-asks]');if(s){e.preventDefault();ASK.log.push(askAnswer(s.dataset.asks));askRender()}},true);
document.addEventListener('submit',e=>{if(!e.target.matches('[data-askf]'))return;e.preventDefault();const v=document.getElementById('askin').value.trim();if(!v)return;ASK.log.push(askAnswer(v));askRender()},true);
window.addEventListener('keydown',e=>{if(e.key==='Escape'&&ASK.open){e.stopImmediatePropagation();ASK.open=false;askRender()}},true);

/* folds the sidebar on narrow screens unless the person chose otherwise */
let FOLD_USER=false;const fold=()=>{if(FOLD_USER)return;const w=innerWidth,want=w<1100&&w>=760;if(!!S.mini!==want){S.mini=want;render()}};
document.addEventListener('click',e=>{if(e.target.closest('[data-a="mini"]'))FOLD_USER=true},true);
addEventListener('resize',()=>{clearTimeout(fold.t);fold.t=setTimeout(fold,120)});setTimeout(fold,0);
/* the Ask composer grows with the text, sends on Enter, and only enables Send when there's something to send */
document.addEventListener('input',e=>{if(e.target.id!=='askin')return;const t=e.target;t.style.height='auto';t.style.height=Math.min(t.scrollHeight,140)+'px';const b=t.parentElement.querySelector('.ask-send');if(b)b.disabled=!t.value.trim()});
document.addEventListener('keydown',e=>{if(e.target.id!=='askin'||e.key!=='Enter'||e.shiftKey||e.isComposing)return;e.preventDefault();const f=e.target.closest('form');if(f&&e.target.value.trim())f.requestSubmit()});
