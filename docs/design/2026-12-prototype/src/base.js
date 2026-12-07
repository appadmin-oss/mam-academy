(function(){
"use strict";
/* ── helpers ── */
const $=s=>document.querySelector(s);
const esc=s=>String(s==null?'':s).replace(/[&<>"']/g,c=>({'&':'&amp;','<':'&lt;','>':'&gt;','"':'&quot;',"'":'&#39;'}[c]));
const NOW=new Date('2026-12-05T17:00:00');
const hrs=h=>new Date(NOW-h*3600e3).toISOString();
const ago=iso=>{const m=Math.max(1,Math.round((NOW-new Date(iso))/60000));return m<60?m+' min':m<1440?Math.round(m/60)+' h':Math.round(m/1440)+' d'};
const naira=n=>'₦'+Number(n).toLocaleString('en-NG');
const ini=n=>String(n).split(/\s+/).map(w=>w[0]).slice(0,2).join('').toUpperCase();
const pl=(n,a,b)=>n+' '+(n===1?a:(b||a+'s'));
document.addEventListener('keydown',()=>document.documentElement.dataset.input='key',true);
document.addEventListener('pointerdown',()=>document.documentElement.dataset.input='pointer',true);

/* ── data (sample) ── */
const ME={name:'Funmi Adeyemi',first:'Funmi',role:'Owner'};
const SLA={messages:24,applications:72,requests:48,approvals:24,payments:24,photos:72,concerns:4};
const SAVED=[
 {l:'Thanks, looking into it',for:null,t:'Hello {first},\n\nThank you for writing to MAM Academy. I’m looking into this now and will come back to you today.\n\n{me}'},
 {l:'Fees and how to pay',for:'money',t:'Hello {first},\n\nYour current balance is shown on the Fees page of the guardian portal. You can pay by card there, or by bank transfer to MAM Academy, GTBank 0123456789, using {child}’s name as the reference.\n\n{me}'},
 {l:'Class times',for:'times',t:'Hello {first},\n\nSaturday classes run 9:00–13:00 at the Lagos main centre. Please arrive ten minutes early so {child} can check in.\n\n{me}'},
 {l:'How to apply',for:'apply',t:'Hello {first},\n\nApplications are made online at academy.mamcentre.org/apply. Choose the programme, complete the form, and we confirm by email within a week.\n\n{me}'},
];
const ITEMS=[
 {id:'c1',cat:'concerns',kind:'Safeguarding concern',icon:'shield-alert',who:'Mrs Grace Okonkwo',at:hrs(3),unread:true,urgent:true,
  title:'My son said an older student hurt him after class',body:'Good afternoon. Chidera came home on Saturday and said an older boy in the ensemble pushed him against the wall and took his phone. He is scared to come back. Please what can be done?',
  note:'Mentions “hurt”. Read this first. If a child may be at risk, follow the safeguarding steps today, not in the queue.',
  facts:[['Child','Chidera Okonkwo, 11'],['Class','Voice Ensemble · Sat 11:00'],['Guardian','Grace Okonkwo · 0803 ••• 412'],['Known to us','Parent of Chidera (Lagos main)']],
  reply:{to:'Grace Okonkwo',first:'Grace',child:'Chidera',purpose:'safe'},
  actions:[{l:'Open a safeguarding case',tone:'primary',done:'Case SG-09 opened; Ngozi (safeguarding lead) told'},{l:'Call the family',done:'Call logged on Chidera’s record'},{l:'Pass to Ngozi',done:'Passed to Ngozi Eze'}]},
 {id:'m1',cat:'messages',kind:'Message',icon:'mail',who:'Mr Ibrahim Hassan',at:hrs(30),unread:true,
  title:'Why was I charged twice for Zainab?',body:'Good morning. I see two charges of ₦92,500 on my statement for November. I only have one child at the academy. Please check and refund the second one.',
  facts:[['Account','Hassan family · 1 child'],['Invoice','INV-2043 · ₦92,500 · 75 d late'],['Payments','None recorded in Nov'],['Known to us','Parent of Zainab (Lagos main)']],
  thread:[{who:'Ibrahim Hassan',at:hrs(30),body:'Good morning. I see two charges of ₦92,500 on my statement for November. I only have one child at the academy. Please check and refund the second one.'}],
  reply:{to:'Ibrahim Hassan',first:'Ibrahim',child:'Zainab',purpose:'money'},
  related:[{id:'q2',t:'Bursary request: Hassan family',s:'Asked for 50% after a job loss'}],relTip:'One family, two open threads. Answer both in one reply.',
  actions:[{l:'Mark done',done:'Marked done'}]},
 {id:'a1',cat:'applications',kind:'Application',icon:'user-plus',who:'Tolu Adebayo',at:hrs(40),unread:false,
  title:'Grand Musician · Piano · Grade 3',body:'Applying for the Grand Musician programme, Saturday piano. Has Grade 3 ABRSM, practising daily.',
  facts:[['Programme','Grand Musician'],['Instrument','Piano · Grade 3'],['Age','12'],['Guardian','Folake Adebayo'],['Audition','Not booked'],['Ready','3 of 5']],
  actions:[{l:'Book audition',tone:'primary',done:'Audition booked for Sat 12 Dec, 10:00; family emailed'},{l:'Ask for documents',note:{l:'What’s missing',req:true,help:'The family reads this in their email.',dflt:'Hello Folake,\n\nThank you for Tolu’s application. Before we book the audition, please upload Tolu’s birth certificate and the Grade 3 certificate on the application page.\n\n'+ME.first}},{l:'Decline',note:{l:'Reason',req:true,help:'They read this. Be kind and specific.'}}]},
 {id:'q2',cat:'requests',kind:'Bursary request',icon:'hand-holding-heart',who:'Hassan family',at:hrs(28),unread:true,
  title:'50% bursary after a job loss',body:'My husband lost his job in October. We are asking for support with Zainab’s fees for the rest of the year so she can continue.',
  facts:[['Child','Zainab Hassan, 9'],['Asked for','50% for 2 terms'],['Owed now','₦92,500'],['Evidence','Letter from employer'],['History','No earlier bursary']],
  actions:[{l:'Approve 50%',tone:'primary',second:true,done:'Sent to a second admin to approve'},{l:'Approve 25%',second:true,done:'Sent to a second admin to approve'},{l:'Decline',note:{l:'Reason',req:true,help:'The family reads this.'}}]},
 {id:'p1',cat:'payments',kind:'Payment to match',icon:'landmark',who:'Adebayo family',at:hrs(26),unread:false,
  title:'₦52,500 transfer · GTBank · “ADEBAYO TOLU T2”',body:'Bank transfer received to MAM Access 0123. Reference matches the Adebayo family.',
  note:'₦52,500 is exactly what the Adebayo family owe on INV-2042, and the reference names them.',
  facts:[['Amount','₦52,500'],['From','GTBank · A. Adebayo'],['Reference','ADEBAYO TOLU T2'],['Best match','INV-2042 · exact']],
  actions:[{l:'Apply to INV-2042',tone:'primary',done:'Applied to INV-2042; receipt sent to Folake Adebayo',undo:true},{l:'Choose another invoice',done:'Opened invoice picker'},{l:'Refund to sender',note:{l:'Reason',req:true,help:'Kept on the ledger.'}}]},
 {id:'p2',cat:'approvals',kind:'Second check',icon:'badge-check',who:'Kemi Okoro',at:hrs(14),unread:false,
  title:'Confirm ₦85,000 from Etim, applied by Kemi',body:'Kemi matched TR-313 to INV-2044. Money needs a second admin before it counts.',
  note:'The reference on this transfer is the Adebayo family’s, reused by the sender. Check the sender’s name before confirming.',
  facts:[['Transfer','TR-313 · ₦85,000'],['Applied to','INV-2044 · Etim family'],['Applied by','Kemi Okoro · 2 d ago'],['Reference','ADEBAYO (reused)']],
  actions:[{l:'Confirm',tone:'primary',done:'Confirmed; receipt sent to the Etim family'},{l:'Send back to Kemi',note:{l:'What to check',req:true,help:'Kemi reads this.'}}]},
 {id:'r1',cat:'requests',kind:'Class change',icon:'arrow-left-right',who:'Mrs Chioma Eze',at:hrs(20),unread:false,
  title:'Move Ada from Saturday to Wednesday piano',body:'Ada has extra lessons on Saturdays from January. Can she move to the Wednesday 16:00 piano group?',
  facts:[['Student','Ada Eze, 10 · Piano Grade 1'],['From','Sat 09:00 · 7 of 8'],['To','Wed 16:00 · 5 of 8'],['Fees','Same price · no change']],
  reply:{to:'Chioma Eze',first:'Chioma',child:'Ada',purpose:'times'},
  actions:[{l:'Move from 23 Jan',tone:'primary',done:'Ada moves to Wed 16:00 from 23 Jan; both instructors told',undo:true},{l:'Decline',note:{l:'Reason',req:true,help:'The family reads this.'}}]},
 {id:'h1',cat:'photos',kind:'Photo change',icon:'image',who:'Zainab Hassan',at:hrs(30),unread:false,
  title:'New ID card photo',body:'Uploaded by Ibrahim Hassan from the guardian portal.',
  facts:[['For','Student ID card'],['Checks','Face centred · plain background'],['Uploaded by','Ibrahim Hassan']],
  actions:[{l:'Approve photo',tone:'primary',done:'Photo approved; card queued for printing',undo:true},{l:'Ask for another',note:{l:'What’s wrong',req:true,help:'The family reads this.',dflt:'The photo is a little dark. Please take another facing a window, with a plain wall behind.'}}]},
 {id:'m2',cat:'messages',kind:'Message',icon:'mail',who:'Dr Kunle Bakare',at:hrs(6),unread:true,
  title:'Recital date clash',body:'The December recital is on the same day as the Lagos Schools Festival. Several of my students are in both. Can we move the recital to the 20th?',
  facts:[['From','Instructor · Strings'],['Students affected','6 of 14'],['Recital','Sat 13 Dec · Main hall']],
  thread:[{who:'Kunle Bakare',at:hrs(6),body:'The December recital is on the same day as the Lagos Schools Festival. Several of my students are in both. Can we move the recital to the 20th?'}],
  reply:{to:'Kunle Bakare',first:'Kunle',child:'',purpose:'times'},actions:[{l:'Mark done',done:'Marked done'}]},
 {id:'m3',cat:'messages',kind:'Message',icon:'mail',who:'Mrs Folake Adebayo',at:hrs(9),unread:false,
  title:'Thank you, and a question about exams',body:'Thank you for the lovely end-of-term report. When do ABRSM exam entries close for TONI?',
  facts:[['Known to us','Parent of Tolu (applicant) and Seun (Piano)']],
  thread:[{who:'Folake Adebayo',at:hrs(9),body:'Thank you for the lovely end-of-term report. When do ABRSM exam entries close for TONI?'},{who:'Sola Ajayi',at:hrs(5),body:'Hello Folake,\n\nThank you! Entries close on 16 January. I’ll send the form next week.\n\nSola',mine:true}],
  reply:{to:'Folake Adebayo',first:'Folake',child:'Seun',purpose:'apply'},actions:[{l:'Mark done',done:'Marked done'}]},
];
const VIEWS=[['all','All','inbox'],['concerns','Concerns','shield-alert'],['messages','Messages','mail'],['requests','Requests','hand'],['applications','Applications','user-plus'],['approvals','Second checks','badge-check'],['payments','Payments','landmark'],['photos','Photos','image']];

/* ── state ── */
const S={mini:(()=>{try{return !!localStorage.getItem('mam.nav.mini')}catch(e){return false}})(),view:'all',sel:null,q:'',chip:'all',sort:'triage',picked:new Set(),handled:0,mode:null,text:'',err:'',tpl:false,undo:null};
let items=ITEMS.map(x=>Object.assign({},x));
const slaOf=it=>{const h=(NOW-new Date(it.at))/3600e3,lim=SLA[it.cat]||48;return h>lim?'bad':h>lim*2/3?'warn':''};
const draftKey=id=>'mam.ib.draft.'+id;
const draftGet=id=>{try{return localStorage.getItem(draftKey(id))||''}catch(e){return''}};
const draftSet=(id,v)=>{try{v?localStorage.setItem(draftKey(id),v):localStorage.removeItem(draftKey(id))}catch(e){}};

/* ── shell: Cloudflare's dashboard sidebar (cloudflare/kumo SidebarFullDemo): header with the account switcher,
      Quick search, unlabelled top items, sentence-case groups, items that expand with a chevron into sub-items on a
      guide line, sliding views with Back (Settings), and a footer that collapses the sidebar to icons.
      Icons are the portals' Lucide outline set in the portals' amber-brown. ── */
const NAV=[
 [null,[['overview','Home','house'],['inbox','Inbox','inbox',{subs:'views'}],['ask','Ask','sparkles']]],
 ['Academy',[['admissions','Admissions','user-plus',{subs:[['admissions','Applications'],['auditions','Auditions'],['letters','Letters'],['bursaries','Bursaries']],n:4}],
   ['people','People','users',{subs:[['members','Students'],['families','Families'],['staff','Staff']]}],
   ['classes','Classes','music',{subs:[['classes','Classes'],['timetable','Timetable'],['attendance','Attendance'],['recitals','Recitals']]}]]],
 ['Finance',[['money','Money','wallet',{subs:[['invoices','Invoices'],['payments','Payments'],['staffpay','Staff pay'],['prices','Price books']]}]]],
 ['Oversight',[['reports','Reports','chart-line'],['compliance','Compliance','shield-check',{subs:[['safeguarding','Safeguarding'],['vetting','Vetting'],['data','Data protection'],['audit','Audit log']]}]]],
];
const SETTINGS_NAV=[['Academy',[['general','General','school'],['centres','Centres','map-pin'],['terms','Terms and dates','calendar'],['prices','Price books','tag']]],['People and access',[['team','Team and access','key-round'],['roles','Roles','users']]],['Connections',[['integrations','Integrations','plug'],['email','Email and WhatsApp','message-circle']]],['Records',[['audit','Audit log','scroll-text'],['data','Data protection','lock']]]];
const OPEN=JSON.parse(localStorage.getItem('mam.nav.open')||'{"inbox":true}');
const ORB={concerns:'o-rose',messages:'o-peach',requests:'o-amber',applications:'o-lilac',approvals:'o-mint',payments:'o-mint',photos:'o-sky'};
const orb=(i,big)=>'<span class="orb '+(ORB[i.cat]||'o-peach')+(big?' lg':'')+'" aria-hidden="true"></span>';
const ic=(n,c)=>'<i data-lucide="'+n+'"'+(c?' class="'+c+'"':'')+'></i>';
const areaOf=p=>{for(const g of NAV)for(const x of g[1]){if(x[0]===p)return x[0];if(x[3]&&Array.isArray(x[3].subs)&&x[3].subs.some(s=>s[0]===p))return x[0]}return p};
function sidebar(page,sub){
 const n=items.length,counts={};VIEWS.forEach(v=>counts[v[0]]=v[0]==='all'?n:items.filter(i=>i.cat===v[0]).length);
 const area=areaOf(page);
 let h='<aside class="cf-side'+(S.mini?' mini':'')+'" aria-label="Console"><div class="cf-head"><button class="cf-acct" title="Switch centre"><img src="assets/mam-logo.png" alt=""><span class="t"><b>MAM Academy</b><small>Lagos · main centre</small></span>'+ic('chevrons-up-down','ac-ico cf-cv')+'</button></div><div class="cf-body">';
 if(page==='settings'){
  h+='<div class="cf-grp"><a class="cf-item" href="#overview">'+ic('arrow-left','ac-ico')+'<span class="t">Back</span></a></div>'+SETTINGS_NAV.map(g=>'<div class="cf-grp"><div class="cf-lab">'+g[0]+'</div>'+g[1].map(x=>'<a class="cf-item'+(x[0]===sub?' on':'')+'" href="#settings/'+x[0]+'"'+(x[0]===sub?' aria-current="page"':'')+' title="'+x[1]+'">'+ic(x[2],'ac-ico')+'<span class="t">'+x[1]+'</span></a>').join('')+'</div>').join('');
 } else {
  h+='<div class="cf-grp"><button class="cf-item cf-search" id="openK" title="Quick search">'+ic('search','ac-ico')+'<span class="t">Quick search…</span><kbd class="t">⌘K</kbd></button></div>';
  h+=NAV.map(g=>'<div class="cf-grp">'+(g[0]?'<div class="cf-lab">'+g[0]+'</div>':'')+g[1].map(x=>{
   const o=x[3]||{},has=!!o.subs,open=has&&(OPEN[x[0]]??(x[0]===area)),on=x[0]===page&&!has;
   const badge=x[0]==='inbox'&&n?'<span class="u-n t">'+n+'</span>':o.n?'<span class="cf-badge t">'+o.n+'</span>':'';
   let a=has?'<button class="cf-item'+(x[0]===area?' in':'')+'" data-tog="'+x[0]+'" aria-expanded="'+open+'" title="'+x[1]+'">'+ic(x[2],'ac-ico')+'<span class="t">'+x[1]+'</span>'+badge+ic('chevron-right','ac-ico cf-chev t')+'</button>'
              :'<a class="cf-item'+(on?' on':'')+'" href="#'+x[0]+'"'+(on?' aria-current="page"':'')+' title="'+x[1]+'">'+ic(x[2],'ac-ico')+'<span class="t">'+x[1]+'</span>'+badge+'</a>';
   if(open&&!S.mini){const subs=o.subs==='views'?VIEWS.map(v=>['inbox/'+v[0],v[1],counts[v[0]],page==='inbox'&&S.view===v[0]]):o.subs.map(s=>[s[0],s[1],0,s[0]===page]);
    a+='<div class="cf-sub">'+subs.map(s=>'<a class="cf-subitem'+(s[3]?' on':'')+'" href="#'+s[0]+'"'+(s[3]?' aria-current="page"':'')+'>'+s[1]+(s[2]?'<span class="cf-badge">'+s[2]+'</span>':'')+'</a>').join('')+'</div>';}
   return a}).join('')+'</div>').join('');
  h+='<div class="cf-grp"><a class="cf-item" href="#settings" title="Settings">'+ic('settings','ac-ico')+'<span class="t">Settings</span>'+ic('chevron-right','ac-ico cf-chev t')+'</a></div>';
 }
 return h+'</div><div class="cf-foot"><span class="u-av" title="'+ME.name+'">'+ini(ME.name)+'</span><span class="t"><b>'+ME.name+'</b><small>'+ME.role+'</small></span><button class="cf-collapse" data-a="mini" aria-label="'+(S.mini?'Expand':'Collapse')+' the sidebar" title="'+(S.mini?'Expand':'Collapse')+' the sidebar">'+ic(S.mini?'panel-left-open':'panel-left-close','ac-ico')+'</button></div></aside>';
}
function shell(page,crumbs,inner,opts){
 opts=opts||{};
 $('#app').innerHTML='<div class="cl"><div class="cf">'+sidebar(page,opts.sub)+'<div class="cf-main"><header class="cf-top"><nav class="cf-crumbs" aria-label="You are here">'+crumbs.map((c,k)=>(k?ic('chevron-right','ac-ico'):'')+(k===crumbs.length-1?'<b>'+esc(c)+'</b>':'<span>'+esc(c)+'</span>')).join('')+'</nav><span class="cf-sp"></span><button class="ap-pill" id="openAsk">'+ic('sparkles','ac-ico')+'Ask</button><button class="ap-btn" aria-label="Notifications">'+ic('bell','ac-ico')+'</button><button class="ap-btn" aria-label="Help">'+ic('circle-help','ac-ico')+'</button></header>'+inner+'</div></div><div class="toast" id="toast" role="status">'+ic('circle-check')+'<span id="tmsg"></span><button id="tundo" hidden>Undo</button></div></div>';
}

/* ── Overview: the guardian Home's anatomy for the office ── */
function overview(){
 const late=items.filter(i=>slaOf(i)==='bad').length,urgent=items.find(i=>i.urgent);
 const q=VIEWS.slice(1).map(v=>[v,items.filter(i=>i.cat===v[0])]).filter(x=>x[1].length);
 shell('overview',['MAM Academy','Home'],'<main class="ov"><div class="ap-h"><div class="k">Saturday 5 December · Lagos</div><h1>Good evening, '+ME.first+'</h1></div>'+
 (urgent?'<section class="hero">'+orb(urgent,1)+'<div class="hero-t"><span class="k">Read first · '+ago(urgent.at)+' ago</span><b>'+esc(urgent.title)+'</b><p>'+esc(urgent.who)+' · '+esc(urgent.kind)+'. If a child may be at risk, follow the safeguarding steps today.</p></div><a class="u-btn sm" href="#inbox/concerns" data-open="'+urgent.id+'">Open the concern</a></section>':'')+
 '<div class="ov-kpis"><div class="ov-kpi"><small>Owed</small><b>'+naira(275000)+'</b><span class="bad">2 invoices over 60 days</span></div><div class="ov-kpi"><small>Collected this term</small><b>'+naira(310000)+'</b><span>53% of '+naira(585000)+'</span></div><div class="ov-kpi"><small>Attendance</small><b>92%</b><span class="ok">Up 3 points on last term</span></div><div class="ov-kpi"><small>Applications</small><b>7</b><span>4 need a next step</span></div></div>'+
 '<div class="ov-grid"><section class="box"><header><b>Needs you</b><span>Oldest first</span><a href="#inbox">Open inbox</a></header><div class="u-group">'+q.map(x=>{const v=x[0],list=x[1],worst=list.some(i=>slaOf(i)==='bad');const old=list.reduce((a,b)=>new Date(a.at)<new Date(b.at)?a:b);
  return '<a class="u-row" href="#inbox/'+v[0]+'">'+ic(v[2],'ac-ico')+'<span><b>'+v[1]+'</b><small>'+esc(old.title)+'</small></span><span class="v">'+(worst?'<span class="u-tag bad">'+list.filter(i=>slaOf(i)==='bad').length+' overdue</span>':'<span class="u-n">'+list.length+'</span>')+ic('chevron-right','ac-ico')+'</span></a>'}).join('')+'</div></section>'+
 '<div class="stack"><section class="box"><header><b>Systems</b><a href="#settings/integrations">Integrations</a></header><div class="u-group">'+[['Paystack','Operational',''],['Email','Operational',''],['WhatsApp (Kapso)','Failing since 14:10','bad'],['Backups','Newest 6 h old',''],['Audit trail','Intact','']].map(r=>'<div class="u-row"><span class="dot '+r[2]+'"></span><span><b style="font-size:15px">'+r[0]+'</b></span><span class="v"'+(r[2]?' style="color:var(--u-bad)"':'')+'>'+r[1]+'</span></div>').join('')+'</div>'+
 '</section><section class="box"><header><b>This term</b><span>DOMI 2026</span></header><div class="u-group" style="padding:16px 18px"><b style="font:600 15px var(--font)">Week 12 of 14 · ends 19 Dec</b><div class="bar"><i style="width:86%"></i></div><p class="u-small">Recital 13 Dec · reports to families 18 Dec</p></div></section></div></div></main>');
}

/* ── Inbox (the NGG model) ── */
function visible(){
 let a=items.filter(i=>S.view==='all'||i.cat===S.view);
 if(S.chip==='unread')a=a.filter(i=>i.unread);
 if(S.chip==='overdue')a=a.filter(i=>slaOf(i)==='bad');
 if(S.chip==='reply')a=a.filter(i=>i.reply);
 if(S.q){const q=S.q.toLowerCase();a=a.filter(i=>(i.who+' '+i.title+' '+i.body+' '+i.kind).toLowerCase().includes(q))}
 const t=i=>(i.urgent?0:1e6)+(slaOf(i)==='bad'?0:5e5)+(new Date(i.at)/1e7);
 a.sort(S.sort==='oldest'?(x,y)=>new Date(x.at)-new Date(y.at):S.sort==='newest'?(x,y)=>new Date(y.at)-new Date(x.at):(x,y)=>(x.urgent?0:1)-(y.urgent?0:1)||(slaOf(x)==='bad'?0:1)-(slaOf(y)==='bad'?0:1)||new Date(x.at)-new Date(y.at));
 return a;
}
function groups(a){
 if(S.sort!=='triage')return [{k:'all',l:'',a}];
 const g=[['urgent','Urgent',i=>i.urgent],['overdue','Past their promise',i=>!i.urgent&&slaOf(i)==='bad'],['new','New',i=>!i.urgent&&slaOf(i)!=='bad'&&i.unread],['waiting','Waiting',i=>!i.urgent&&slaOf(i)!=='bad'&&!i.unread]];
 return g.map(x=>({k:x[0],l:x[1],a:a.filter(x[2])})).filter(x=>x.a.length);
}
function inbox(){
 const a=visible(),sel=items.find(i=>i.id===S.sel)||null;
 const vname=(VIEWS.find(v=>v[0]===S.view)||[,'All'])[1];
 const overdueN=items.filter(i=>(S.view==='all'||i.cat===S.view)&&slaOf(i)==='bad').length;
 const list='<section class="sv-list" aria-label="Items"><div class="lh"><h2>'+(S.view==='all'?'Inbox':vname)+'</h2></div><div class="sub">'+pl(a.length,'item')+' waiting · '+overdueN+' past their promise</div>'+
  '<div class="tools"><label class="sbox">'+ic('search','ac-ico')+'<input id="ibq" placeholder="Search" value="'+esc(S.q)+'" aria-label="Search"><kbd>S</kbd></label>'+
  '<div class="ap-seg" role="group" aria-label="Show">'+[['all','All'],['unread','Unread'],['overdue','Overdue',overdueN],['reply','To reply']].map(c=>'<button data-chip="'+c[0]+'" class="'+(S.chip===c[0]?'on':'')+'" aria-pressed="'+(S.chip===c[0])+'">'+c[1]+(c[2]?'<span class="n">'+c[2]+'</span>':'')+'</button>').join('')+'</div>'+
  '<div class="order"><span>'+(S.picked.size?S.picked.size+' selected · <button class="lnk" data-a="clearPick">Clear</button>':'Needs you first, oldest on top')+'</span><select id="ibsort" aria-label="Order"><option value="triage"'+(S.sort==='triage'?' selected':'')+'>Needs you first</option><option value="oldest"'+(S.sort==='oldest'?' selected':'')+'>Oldest first</option><option value="newest"'+(S.sort==='newest'?' selected':'')+'>Newest first</option></select></div></div>'+
  '<div class="rows">'+(!items.length?'<div class="det-empty" style="padding:40px 20px"><b>Nothing needs you.</b><span class="u-small">You handled '+pl(S.handled,'item')+'. New work appears here as it arrives.</span></div>':!a.length?'<div class="det-empty" style="padding:40px 20px"><b>Nothing here</b><span class="u-small">'+(S.q?'No item matches “'+esc(S.q)+'”.':'This view is clear.')+'</span><button class="u-btn t sm" data-a="showAll">Show everything</button></div>':
  groups(a).map(g=>(g.l?'<div class="grp'+(g.k==='urgent'||g.k==='overdue'?' bad':'')+'">'+g.l+' · '+g.a.length+'</div>':'')+g.a.map(rowHtml).join('')).join(''))+'</div>'+
  '<div class="foot">Replies promised: messages 24 h · requests 48 h · applications 3 days'+(S.handled?' · '+pl(S.handled,'item')+' handled':'')+'</div></section>';
 shell('inbox',['MAM Academy','Inbox',vname],'<div class="ib">'+list+pane(sel)+'</div>');
 const t=$('textarea#ibta');if(t&&S.focusTa){t.focus();t.setSelectionRange(t.value.length,t.value.length);S.focusTa=false}
}
function rowHtml(i){
 const s=slaOf(i);
 return '<a class="'+(S.sel===i.id?'on ':'')+(i.unread?'unread':'')+'" data-open="'+i.id+'">'+orb(i)+'<span><b>'+esc(i.who)+'</b><small>'+esc(i.kind)+' · '+esc(i.title)+'</small></span><span class="v"><span class="age'+(s==='bad'?' bad':'')+'">'+ago(i.at)+'</span>'+(i.urgent?'<span class="u-tag bad">Urgent</span>':s==='bad'?'<span class="u-tag bad">Overdue</span>':i.actions.some(x=>x.second)?'<span class="u-tag wait">2 admins</span>':i.thread&&i.thread.some(m=>m.mine)?'<span class="u-tag ok">Replied</span>':'')+'</span></a>';
}
function pane(i){
 if(!i)return '<section class="sv-det"><div class="det-empty"><b>Choose an item</b><span class="u-small">J and K move through the list. 1–9 run the actions.</span></div></section>';
 const s=slaOf(i),note=typeof S.mode==='number'?i.actions[S.mode]:null,composing=S.mode==='reply'||note;
 const quick=i.actions.map((a,k)=>(!a.note&&a.tone!=='primary')?'<button class="ap-pill" data-act="'+k+'">'+a.l+'</button>':'').join('');
 const decide=i.actions.map((a,k)=>(a.note||a.tone==='primary')?'<button class="u-btn sm'+(a.tone==='primary'?'':/decline|refund/i.test(a.l)?' d':' s')+'" data-act="'+k+'">'+a.l+' <kbd>'+(k+1)+'</kbd></button>':'').join('');
 const tpls=i.reply?SAVED.filter(t=>!t.for||t.for===i.reply.purpose).concat(SAVED.filter(t=>t.for&&t.for!==i.reply.purpose)):[];
 return '<section class="sv-det" aria-label="'+esc(i.who)+'"><div class="top">'+orb(i,1)+'<span class="tt"><h1>'+esc(i.title)+'</h1><small>'+esc(i.who)+' · '+esc(i.kind)+' · <span style="color:'+(s==='bad'?'var(--u-bad)':'inherit')+'">'+(s==='bad'?'overdue, waiting ':'waiting ')+ago(i.at)+'</span>'+(i.actions.some(a=>a.second)?'<span class="u-tag wait">Needs a second admin</span>':'')+'</small></span><span class="tools">'+quick+'<button class="ap-btn" aria-label="More">'+ic('ellipsis','ac-ico')+'</button></span></div>'+
 (i.note?'<div class="u-banner '+(i.urgent?'bad':'wait')+'">'+ic(i.urgent?'triangle-alert':'lightbulb','ac-ico')+'<span>'+esc(i.note)+'</span></div>':'')+
 (i.facts.length?'<dl class="kv">'+i.facts.map(f=>'<div><dt>'+esc(f[0])+'</dt><dd>'+esc(f[1])+'</dd></div>').join('')+'</dl>':'')+
 '<ol class="thread">'+(i.thread||[{who:i.who,at:i.at,body:i.body}]).map(m=>'<li class="msg'+(m.mine?' mine':'')+'"><div class="meta"><b>'+esc(m.who)+'</b> · '+ago(m.at)+' ago'+(m.mine?' · emailed':'')+'</div><p class="bub">'+esc(m.body)+'</p></li>').join('')+'</ol>'+
 (i.related&&i.related.length?'<section class="rel"><div class="u-lab">Also waiting from '+esc(i.who.replace(/^(Mr|Mrs|Dr) /,''))+'</div>'+(i.relTip?'<div class="u-banner" style="margin-bottom:8px">'+ic('lightbulb','ac-ico')+'<span>'+esc(i.relTip)+'</span></div>':'')+'<div class="u-group">'+i.related.map(r=>'<a class="u-row" data-open="'+r.id+'">'+ic('hand-heart','ac-ico')+'<span><b>'+esc(r.t)+'</b><small>'+esc(r.s)+'</small></span><span class="v">'+ic('chevron-right','ac-ico')+'</span></a>').join('')+'</div></section>':'')+
 '<div class="compose'+(composing?' on':'')+'">'+(composing?'<div class="hd">'+(note?esc(note.l)+'<span>'+esc(note.note.help)+'</span>':'Reply to '+esc(i.reply.to)+'<span>· emailed and kept on the record</span>')+
  (S.mode==='reply'?'<div class="tpl"><button class="lnk" data-a="tpl">'+ic('zap','ac-ico')+'Saved replies</button>'+(S.tpl?'<div class="menu" role="menu">'+tpls.map(t=>'<button role="menuitem" data-tpl="'+SAVED.indexOf(t)+'"><span style="flex:1">'+t.l+'</span>'+(t.for&&t.for===i.reply.purpose?'<span class="u-tag ok">Suggested</span>':'')+'</button>').join('')+'</div>':'')+'</div>':'<button class="lnk tpl" data-a="cancelNote" style="margin-left:auto">Cancel</button>')+'</div>'+
  '<textarea id="ibta" placeholder="'+(note?esc(note.note.help):'Write a reply. It is emailed to them and kept here.')+'" aria-label="'+(note?esc(note.note.l):'Reply')+'">'+esc(S.text)+'</textarea>'+
  '<div class="ft"><span class="u-small'+(S.err?' err':'')+'">'+(S.err||(note?'':(S.text?'Draft kept on this device · ':'')+'⌘↵ send · ⇧⌘↵ send and close'))+'</span>'+(note?'<button class="u-btn sm'+(/decline|refund/i.test(note.l)?' d':'')+'" data-a="submit">'+esc(note.l)+'</button>':'<button class="u-btn s sm" data-a="sendClose">Send and close</button><button class="u-btn sm" data-a="send">'+ic('send','ac-ico')+'Send</button>')+'</div>':'')+
 (!note&&decide?'<div class="ft">'+decide+'<span class="keys" style="margin-left:auto">J/K move · X select'+(i.reply?' · R reply':'')+'</span></div>':!note?'<div class="ft"><span class="keys">J/K move · X select'+(i.reply?' · R reply':'')+' · E done</span></div>':'')+'</div></section>';
}
function bulkActs(){const p=items.filter(i=>S.picked.has(i.id));if(!p.length)return[];if(p.every(i=>i.actions.some(a=>a.l==='Mark done')))return['Mark done'];if(p.every(i=>i.cat==='photos'))return['Approve photos'];return[]}

/* ── actions ── */
function toast(msg,undo){const t=$('#toast');$('#tmsg').textContent=msg;const u=$('#tundo');u.hidden=!undo;u.onclick=()=>{undo&&undo();t.classList.remove('on')};t.classList.add('on');clearTimeout(toast.h);toast.h=setTimeout(()=>t.classList.remove('on'),undo?8000:4000)}
function openItem(id){S.sel=id;const i=items.find(x=>x.id===id);if(i){i.unread=false;S.mode=i.reply?'reply':null;S.text=i.reply?(draftGet(id)||''):'';S.err='';S.tpl=false}render()}
function resolve(i,a,why){
 const idx=items.indexOf(i),snapshot=Object.assign({},i);
 if(a.keep){toast(a.done);return}
 items.splice(idx,1);S.handled++;S.picked.delete(i.id);draftSet(i.id,'');
 const vis=visible();S.sel=(vis[Math.min(idx,vis.length-1)]||{}).id||null;
 if(S.sel)openItem(S.sel);else render();
 toast(a.done+(why?'':''),a.undo?()=>{items.splice(idx,0,snapshot);S.handled--;S.sel=snapshot.id;render()}:null);
}
function choose(k){const i=items.find(x=>x.id===S.sel);if(!i)return;const a=i.actions[k];if(!a)return;
 if(a.note){S.mode=k;S.text=a.note.dflt||'';S.err='';S.focusTa=true;render();return}
 resolve(i,a);
}
function send(close){const i=items.find(x=>x.id===S.sel);const body=S.text.trim();if(!body){S.err='Write the reply first.';render();return}
 i.thread=(i.thread||[{who:i.who,at:i.at,body:i.body}]).concat([{who:ME.name,at:NOW.toISOString(),body,mine:true}]);draftSet(i.id,'');S.text='';
 if(close){resolve(i,{l:'Send and close',done:'Reply emailed to '+i.reply.to+'; item closed'})}else{render();toast('Reply emailed to '+i.reply.to)}
}

function settings(sub){const t=(SETTINGS_NAV.flatMap(g=>g[1]).find(x=>x[0]===sub)||['','General'])[1];
 shell('settings',['MAM Academy','Settings',t],'<main class="ov"><div class="ap-h"><div class="k">Settings</div><h1>'+t+'</h1></div><div class="u-group" style="max-width:760px"><div class="u-row noi"><span><b>Academy details</b><small>Name, address and contact shown to families</small></span><span class="v">'+ic('chevron-right','ac-ico')+'</span></div><div class="u-row noi"><span><b>Time zone</b><small>Lagos (UTC+01:00)</small></span><span class="v">'+ic('chevron-right','ac-ico')+'</span></div></div></main>',{sub});}
function soon(p){const lab=(()=>{for(const g of NAV)for(const x of g[1]){if(x[0]===p)return x[1];if(x[3]&&Array.isArray(x[3].subs)){const f=x[3].subs.find(z=>z[0]===p);if(f)return f[1]}}return p})();shell(p,['MAM Academy',lab],'<main class="ov"><div class="ap-h"><h1>'+esc(lab)+'</h1></div><div class="u-group" style="max-width:760px;padding:20px"><p class="u-p">This screen is built next, on the same parts as Inbox.</p></div></main>')}
/* ── router + events ── */
function render(){_render();if(window.lucide)lucide.createIcons({attrs:{class:'ac-ico'}})}
function _render(){
 const h=location.hash.slice(1)||'overview',[area,sub]=h.split('/');
 if(area==='inbox'){if(sub&&VIEWS.some(v=>v[0]===sub)&&S.view!==sub){S.view=sub;S.sel=null}inbox()}
 else if(area==='settings')settings(sub||'general'); else if(area==='overview'||!area)overview(); else soon(area);
}
addEventListener('hashchange',render);
document.addEventListener('click',e=>{
 const tg=e.target.closest('[data-tog]');if(tg){const k=tg.dataset.tog;OPEN[k]=!(tg.getAttribute('aria-expanded')==='true');try{localStorage.setItem('mam.nav.open',JSON.stringify(OPEN))}catch(e){}if(S.mini){S.mini=false}render();return}
 const t=e.target.closest('[data-view],[data-chip],[data-open],[data-pick],[data-act],[data-a],[data-tpl],[data-bulk],#openK,#openAsk');if(!t)return;
 if(t.dataset.pick){e.stopPropagation();const id=t.dataset.pick;S.picked.has(id)?S.picked.delete(id):S.picked.add(id);render();return}
 if(t.dataset.view){S.view=t.dataset.view;S.sel=null;S.picked.clear();location.hash='inbox/'+S.view;return}
 if(t.dataset.chip){S.chip=t.dataset.chip;render();return}
 if(t.dataset.open){if(location.hash.indexOf('#inbox')!==0){location.hash='inbox'}openItem(t.dataset.open);return}
 if(t.dataset.act!=null){choose(+t.dataset.act);return}
 if(t.dataset.tpl!=null){const i=items.find(x=>x.id===S.sel),tp=SAVED[+t.dataset.tpl];S.text=tp.t.replace('{first}',i.reply.first).replace(/\{child\}/g,i.reply.child||'your child').replace('{me}',ME.first);S.tpl=false;S.focusTa=true;draftSet(i.id,S.text);render();return}
 if(t.dataset.bulk){const p=items.filter(i=>S.picked.has(i.id));p.forEach(i=>{items.splice(items.indexOf(i),1);S.handled++});S.picked.clear();S.sel=null;render();toast(pl(p.length,'item')+' '+(t.dataset.bulk==='Mark done'?'marked done':'approved'));return}
 const a=t.dataset.a;
 if(a==='mini'){S.mini=!S.mini;try{localStorage.setItem('mam.nav.mini',S.mini?'1':'')}catch(e){}render();return}
 if(a==='tpl'){S.tpl=!S.tpl;render();return}
 if(a==='cancelNote'){const i=items.find(x=>x.id===S.sel);S.mode=i.reply?'reply':null;S.text=i.reply?draftGet(i.id):'';S.err='';render();return}
 if(a==='submit'){const i=items.find(x=>x.id===S.sel),n=i.actions[S.mode];if(n.note.req&&!S.text.trim()){S.err='Enter '+n.note.l.toLowerCase()+' first.';render();return}resolve(i,{l:n.l,done:n.l+': sent to '+(i.reply?i.reply.to:i.who)});return}
 if(a==='send')return send(false);
 if(a==='sendClose')return send(true);
 if(a==='clearPick'){S.picked.clear();render();return}
 if(a==='showAll'){S.q='';S.chip='all';render();return}
});
document.addEventListener('input',e=>{
 if(e.target.id==='ibq'){S.q=e.target.value;const pos=e.target.selectionStart;render();const n=$('#ibq');n.focus();n.setSelectionRange(pos,pos)}
 if(e.target.id==='ibta'){S.text=e.target.value;if(S.mode==='reply')draftSet(S.sel,S.text);if(S.err){S.err=''}}
});
document.addEventListener('change',e=>{if(e.target.id==='ibsort'){S.sort=e.target.value;render()}});
document.addEventListener('keydown',e=>{
 const typing=/INPUT|TEXTAREA|SELECT/.test(document.activeElement.tagName);
 if(e.target.id==='ibta'&&(e.metaKey||e.ctrlKey)&&e.key==='Enter'){e.preventDefault();S.mode==='reply'?send(e.shiftKey):document.querySelector('[data-a=submit]').click();return}
 if(e.key==='Escape'&&typeof S.mode==='number'){document.querySelector('[data-a=cancelNote]')?.click();return}
 if(typing||e.metaKey||e.ctrlKey||e.altKey)return;
 if(!location.hash.startsWith('#inbox'))return;
 const vis=visible(),ix=vis.findIndex(i=>i.id===S.sel);
 if(e.key==='j'||e.key==='k'){e.preventDefault();const n=vis[Math.max(0,Math.min(vis.length-1,ix+(e.key==='j'?1:-1)))]||vis[0];if(n)openItem(n.id);document.querySelector('.ib-row.on')?.scrollIntoView({block:'nearest'});return}
 if(e.key==='s'){e.preventDefault();$('#ibq')?.focus();return}
 const sel=items.find(i=>i.id===S.sel);if(!sel)return;
 if(e.key==='x'){S.picked.has(sel.id)?S.picked.delete(sel.id):S.picked.add(sel.id);render();return}
 if(e.key==='r'&&sel.reply){e.preventDefault();$('#ibta')?.focus();return}
 if(e.key==='e'){const k=sel.actions.findIndex(a=>a.l==='Mark done');if(k>-1)choose(k);return}
 if(/^[1-9]$/.test(e.key)){const k=+e.key-1;if(sel.actions[k])choose(k)}
});
render();
window.__mam={S,items,openItem};
})();
