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
const pl=(n,a,b)=>n+' '+(n===1?a:(b||(/(s|sh|ch|x)$/.test(a)?a+'es':/[^aeiou]y$/.test(a)?a.slice(0,-1)+'ies':a+'s')));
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
 {id:'q2',cat:'requests',kind:'Bursary request',icon:'heart-handshake',who:'Hassan family',at:hrs(28),unread:true,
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
const F={kinds:[],family:null,assignee:[],promise:null};
const S={mini:(()=>{try{return !!localStorage.getItem('mam.nav.mini')}catch(e){return false}})(),view:'all',sel:null,q:'',chip:'all',sort:'triage',picked:new Set(),handled:0,mode:null,text:'',err:'',tpl:false,undo:null};
const STAFF=[['me','Funmi Adeyemi','You'],['ngozi','Ngozi Obi','Safeguarding lead'],['tunde','Tunde Bello','Accounts'],['aisha','Aisha Musa','Admissions']];
const CENTRES=[['lagos','Lagos · main centre','Ikoyi'],['lekki','Lekki studio','Admiralty Way'],['abuja','Abuja','Wuse 2']];
const famOf=w=>{const s=String(w).replace(/^(Mrs|Mr|Dr|Ms)\s+/,'').replace(/ family$/,'').split(/\s+/).pop();return s};
let items=ITEMS.map((x,k)=>Object.assign({assignee:x.cat==='concerns'?'ngozi':x.cat==='payments'||x.cat==='approvals'?'tunde':x.cat==='applications'?'aisha':k%3?'me':null},x));
const slaOf=it=>{const h=(NOW-new Date(it.at))/3600e3,lim=SLA[it.cat]||48;return h>lim?'bad':h>lim*2/3?'warn':''};
const draftKey=id=>'mam.ib.draft.'+id;
const draftGet=id=>{try{return localStorage.getItem(draftKey(id))||''}catch(e){return''}};
const draftSet=(id,v)=>{try{v?localStorage.setItem(draftKey(id),v):localStorage.removeItem(draftKey(id))}catch(e){}};

/* ── Chrome. Sidebar: Cloudflare's dashboard sidebar, as in its current product (sub-items indented under an
      open item, chevrons at the right, sentence-case group labels, an outlined "New" badge, a footer holding only
      the collapse control). Everything right of it: the ElevenLabs API platform's chrome and page anatomy
      (top bar with breadcrumbs and quiet outlined buttons; page title with actions; underline tabs with icons;
      a toolbar of search, segmented filter and buttons; "+ filter" chips; content in bordered cards; a side panel).
      Drawn with the approved MAM portal components (u-btn, u-chip, u-tag, u-n, ap-seg, u-field, u-av, u-banner,
      u-sheet) and the portals' Lucide outline icons. Icon principle (ElevenLabs): every nav item, tab and
      control carries one small monochrome icon; colour is kept for status and for the amber "needs you" count. ── */
const NAV=[
 [null,[['overview','Home','house'],['inbox','Inbox','inbox',{subs:'views'}]]],
 ['Academy',[['admissions','Admissions','user-plus',{subs:[['admissions','Applications'],['auditions','Auditions'],['letters','Letters'],['bursaries','Bursaries']]}],
   ['people','People','users',{subs:[['members','Students'],['families','Families'],['staff','Staff']]}],
   ['classes','Classes','music',{subs:[['classes','Classes'],['timetable','Timetable'],['attendance','Attendance'],['recitals','Recitals']]}]]],
 ['Finance',[['money','Money','wallet',{subs:[['invoices','Invoices'],['payments','Payments'],['staffpay','Staff pay'],['prices','Price books']]}]]],
 ['Oversight',[['reports','Reports','chart-no-axes-column'],['compliance','Compliance','shield-check',{subs:[['safeguarding','Safeguarding'],['vetting','Vetting'],['data','Data protection'],['audit','Audit log']]}]]],
 ['Manage academy',[['settings','Settings','sliders-horizontal']]],
];
const SETTINGS_NAV=[['Academy',[['general','General','building-2'],['centres','Centres','map-pin'],['terms','Terms and dates','calendar-days'],['prices','Price books','tag']]],['People and access',[['team','Team and access','key-round'],['roles','Roles','users']]],['Connections',[['integrations','Integrations','plug'],['email','Email and WhatsApp','message-circle']]],['Records',[['audit','Audit log','scroll-text'],['data','Data protection','lock']]]];
/* Cloudflare: one section open at a time. null = follow the current page's section; '' = all closed */
let OPEN_SEC=null;
const ASK_SVG='<svg class="ac-ico" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.6" stroke-linecap="round" aria-hidden="true"><path d="M12 3v4M12 17v4M3 12h4M17 12h4M6.3 6.3l2.5 2.5M15.2 15.2l2.5 2.5"/></svg>';
const ic=(n,c)=>n==='ask'?ASK_SVG:'<i data-lucide="'+n+'"'+(c?' class="'+c+'"':'')+'></i>';
const areaOf=p=>{for(const g of NAV)for(const x of g[1]){if(x[0]===p)return x[0];if(x[3]&&Array.isArray(x[3].subs)&&x[3].subs.some(s=>s[0]===p))return x[0]}return p};
const labelOf=p=>{for(const g of NAV)for(const x of g[1]){if(x[0]===p)return x[1];if(x[3]&&Array.isArray(x[3].subs)){const f=x[3].subs.find(z=>z[0]===p);if(f)return f[1]}}return p};

function sidebar(page,sub){
 const n=items.length,counts={};VIEWS.forEach(v=>counts[v[0]]=v[0]==='all'?n:items.filter(i=>i.cat===v[0]).length);
 const area=areaOf(page);
 let h='<aside class="cf'+(S.mini?' mini':'')+'" aria-label="Console"><div class="cf-head"><button class="cf-acct" data-ddo="centre" aria-haspopup="listbox" aria-expanded="false" title="Switch centre"><img src="assets/mam-logo.png" alt=""><span class="t"><b>MAM Academy</b><small>'+esc(CENTRES.find(c=>c[0]===(S.centre||'lagos'))[1])+'</small></span>'+ic('chevrons-up-down','cf-cv')+'</button></div>';
 h+='<div class="cf-body">';
 if(page==='settings'){
  h+='<div class="cf-g cf-back"><a class="cf-i" href="#overview">'+ic('arrow-left')+'<span class="t">Back</span></a></div>'+
     SETTINGS_NAV.map(g=>'<div class="cf-g"><div class="cf-l">'+g[0]+'</div>'+g[1].map(x=>'<a class="cf-i'+(x[0]===sub?' on':'')+'" href="#settings/'+x[0]+'"'+(x[0]===sub?' aria-current="page"':'')+' title="'+x[1]+'">'+ic(x[2])+'<span class="t">'+x[1]+'</span></a>').join('')+'</div>').join('');
 } else {
  h+='<div class="cf-g cf-back"><button class="cf-i cf-q" id="openK" title="Quick search">'+ic('search')+'<span class="t">Quick search…</span><kbd class="t">⌘K</kbd></button></div>';
  h+=NAV.map(g=>'<div class="cf-g">'+(g[0]?'<div class="cf-l">'+g[0]+'</div>':'')+g[1].map(x=>{
   const o=x[3]||{},has=!!o.subs,open=has&&!S.mini&&(OPEN_SEC===null?x[0]===area:OPEN_SEC===x[0]),on=x[0]===page&&!has;
   const tail=(x[0]==='inbox'&&n?'<span class="u-n t">'+n+'</span>':'')+(o.badge?'<span class="cf-new t">'+o.badge+'</span>':'');
   let a=has?'<button class="cf-i'+(x[0]===area?' in':'')+'" data-tog="'+x[0]+'" aria-expanded="'+open+'" title="'+x[1]+'">'+ic(x[2])+'<span class="t">'+x[1]+'</span>'+tail+ic(open?'chevron-down':'chevron-right','cf-chev t')+'</button>'
              :'<a class="cf-i'+(on?' on':'')+'" href="#'+x[0]+'"'+(on?' aria-current="page"':'')+' title="'+x[1]+'">'+ic(x[2])+'<span class="t">'+x[1]+'</span>'+tail+(x[0]==='settings'?ic('chevron-right','cf-chev t'):'')+'</a>';
   if(open){const subs=o.subs==='views'?VIEWS.map(v=>['inbox/'+v[0],v[1],counts[v[0]],page==='inbox'&&S.view===v[0]]):o.subs.map(s=>[s[0],s[1],0,s[0]===page]);
    a+='<div class="cf-sub">'+subs.map(s=>'<a class="cf-s'+(s[3]?' on':'')+'" href="#'+s[0]+'"'+(s[3]?' aria-current="page"':'')+'>'+s[1]+(s[2]?'<span class="cf-c">'+s[2]+'</span>':'')+'</a>').join('')+'</div>';}
   return a}).join('')+'</div>').join('');
 }
 return h+'</div><div class="cf-foot"><button class="cf-icon" data-a="mini" aria-label="'+(S.mini?'Expand':'Collapse')+' the sidebar" title="'+(S.mini?'Expand':'Collapse')+' the sidebar">'+ic('panel-left')+'</button></div></aside>';
}
function shell(page,crumbs,inner){
 $('#app').innerHTML='<div class="cl"><div class="app">'+sidebar(page,S.setSub)+'<div class="main"><header class="bar"><nav class="crumbs" aria-label="You are here">'+crumbs.map((c,k)=>(k?ic('chevron-right','sep'):'')+(k===crumbs.length-1?'<b>'+esc(c)+'</b>':'<span>'+esc(c)+'</span>')).join('')+'</nav><span class="sp"></span>'+
  '<a class="qb" href="#">View site</a><button class="qb" id="openAsk">'+ic('ask')+'Ask</button><button class="bar-ico bd" aria-label="Notifications">'+ic('bell')+'<span class="dot"></span></button><span class="u-av sm" title="'+ME.name+'">'+ini(ME.name)+'</span></header>'+
  '<div class="scroll">'+inner+'</div></div></div><div class="toast" id="toast" role="status">'+ic('circle-check')+'<span id="tmsg"></span><button id="tundo" hidden>Undo</button></div></div>';
}
/* page anatomy (ElevenLabs): title + actions, underline tabs with icons */
function head(title,actions,tabs){
 return '<div class="ph"><h1>'+esc(title)+'</h1><div class="ph-a">'+(actions||'')+'</div></div>'+
  (tabs?'<nav class="tabs" role="tablist">'+tabs.map(t=>'<a class="tab'+(t.on?' on':'')+'"'+(t.tab?' data-tab="'+t.tab+'"':'')+' role="tab" aria-selected="'+!!t.on+'" href="'+(t.href||'#')+'">'+ic(t.i)+t.l+(t.n!=null?'<span class="tn">'+t.n+'</span>':'')+'</a>').join('')+'</nav>':'');
}
const statusOf=i=>i.urgent?['bad','Urgent']:slaOf(i)==='bad'?['bad','Overdue']:i.actions.some(a=>a.second)?['wait','Second admin']:i.thread&&i.thread.some(m=>m.mine)?['ok','Replied']:i.unread?['new','New']:['','Waiting'];

/* ── Home ── */
function overview(){
 const late=items.filter(i=>slaOf(i)==='bad').length;
 const days=[62,71,58,80,76,84,79,88,74,91,86,92];
 const top=visible().slice(0,5);
 shell('overview',['Home'],'<div class="pg">'+head('Good evening, '+ME.first,'<a class="lk" href="#reports">'+ic('chart-no-axes-column')+'Reports</a><button class="u-btn sm">'+ic('plus')+'Create</button>')+
 '<div class="stats">'+[['Owed',naira(275000),'2 invoices over 60 days','bad'],['Collected this term',naira(310000),'53% of '+naira(585000),''],['Attendance','92%','Up 3 points on last term','ok'],['Waiting on staff',String(items.length),late+' past their promise',late?'bad':'']].map(k=>'<div class="stat"><small>'+k[0]+'</small><b>'+k[1]+'</b><span class="'+k[3]+'">'+k[2]+'</span></div>').join('')+'</div>'+
 '<section class="card chart"><div class="ch"><b>Attendance</b><span>Last 12 weeks · Saturday classes</span><span class="sp"></span><div class="ap-seg mini" data-n="3"><button class="on">Weeks</button><button>Terms</button><button>Years</button></div></div><div class="bars">'+days.map((d,k)=>'<i style="height:'+d+'%" class="'+(k===days.length-1?'now':'')+'" title="Week '+(k+1)+': '+d+'%"></i>').join('')+'</div><div class="ax"><span>Week 1</span><span>Week 12 · this week</span></div></section>'+
 '<section class="card"><div class="ch"><b>Needs you</b><span>Most urgent first</span><span class="sp"></span><a class="lk" href="#inbox">Open inbox '+ic('arrow-right')+'</a></div>'+table(top,true)+'</section></div>');
}

/* ── Inbox: Request-log anatomy ── */
function table(list,compact){
 if(!list.length)return '<div class="u-empty"><div class="art">'+ic('inbox')+'</div><h2>Nothing needs you.</h2><p>New work appears here as it arrives.</p></div>';
 return '<table class="tb"><thead><tr><th class="c-st">Status</th><th>Item</th><th class="c-fr">From</th><th class="r">Waiting</th><th class="c-k"></th></tr></thead><tbody>'+
 list.map(i=>{const st=statusOf(i);return '<tr data-open="'+i.id+'" class="'+(!compact&&S.sel===i.id?'on':'')+(i.unread?' un':'')+'"><td class="c-st"><span class="sd '+st[0]+'"><i></i>'+st[1]+'</span></td><td><b>'+esc(i.title)+'</b><span class="kind">'+ic(i.icon)+esc(i.kind)+'</span></td><td class="c-fr"><span class="who">'+ic('user-round')+esc(i.who)+'</span></td><td class="r"><span class="age '+(slaOf(i)==='bad'?'bad':'')+'">'+ago(i.at)+'</span></td><td class="c-k"><button class="kb" data-ddo="row" data-id="'+i.id+'" aria-haspopup="menu" aria-expanded="false" aria-label="Actions for '+esc(i.title)+'">'+ic('ellipsis')+'</button></td></tr>'}).join('')+'</tbody></table>';
}
function inbox(){
 const a=visible(),sel=items.find(i=>i.id===S.sel)||null;
 const vname=(VIEWS.find(v=>v[0]===S.view)||[,'All'])[1];
 const overdueN=items.filter(i=>(S.view==='all'||i.cat===S.view)&&slaOf(i)==='bad').length;
 const body='<div class="pg'+(sel?' with-panel':'')+'">'+head('Inbox','<a class="lk" href="#">'+ic('clock')+'Reply promises</a><button class="u-btn sm">'+ic('pen-line')+'New message</button>',
  [{l:'Waiting',i:'inbox',on:true,n:items.length,href:'#inbox/'+S.view},{l:'Done today',i:'circle-check',n:S.handled,href:'#inbox/'+S.view},{l:'Snoozed',i:'alarm-clock',n:0,href:'#inbox/'+S.view}])+
  '<div class="tools"><label class="u-field srch"><span class="in">'+ic('search')+'<input id="ibq" placeholder="Search people, invoices, applications…" value="'+esc(S.q)+'" aria-label="Search"><kbd>S</kbd></span></label>'+
  '<div class="ap-seg" data-n="4" role="group" aria-label="Show">'+[['all','All'],['unread','Unread'],['overdue','Overdue',overdueN],['reply','To reply']].map(c=>'<button data-chip="'+c[0]+'" class="'+(S.chip===c[0]?'on':'')+'" aria-pressed="'+(S.chip===c[0])+'">'+c[1]+(c[2]?' '+c[2]:'')+'</button>').join('')+'</div>'+
  '<button class="sel" data-ddo="sort" aria-haspopup="listbox" aria-expanded="false">'+ic('arrow-down-wide-narrow')+'<span>'+({triage:'Needs you first',oldest:'Oldest first',newest:'Newest first'})[S.sort]+'</span>'+ic('chevron-down')+'</button></div>'+
  '<div class="u-chips adds">'+chips()+'</div>'+
  '<section class="card">'+(S.view!=='all'?'<div class="ch"><b>'+vname+'</b><span>'+pl(a.length,'item')+'</span></div>':'')+table(a)+'</section>'+
  '<p class="foot">'+ic('clock')+'Replies promised: messages 24 h · requests 48 h · applications 3 days.'+(S.handled?' '+pl(S.handled,'item')+' handled today.':'')+'</p></div>'+drawer(sel);
 shell('inbox',['Inbox',vname],body);
 if(S.scrollEnd){const pb=$('.pn-b');if(pb)pb.scrollTop=pb.scrollHeight;S.scrollEnd=false}
 const t=$('textarea#ibta');if(t&&S.focusTa){t.focus();t.setSelectionRange(t.value.length,t.value.length);S.focusTa=false}
}
/* the side panel: the portals' u-sheet, docked right (480px, DESIGN-BRIEF); J/K swap its content without animation */
function drawer(i){
 if(!i)return '';
 const st=statusOf(i),note=typeof S.mode==='number'?i.actions[S.mode]:null,composing=(S.mode==='reply'&&S.pv==='thread')||note;
 const prim=i.actions.map((a,k)=>(a.note||a.tone==='primary')?'<button class="u-btn'+(a.tone==='primary'?'':/decline|refund/i.test(a.l)?' d':' t')+'" data-act="'+k+'">'+a.l+'</button>':'').join('');
 const quick=i.actions.map((a,k)=>(!a.note&&a.tone!=='primary')?'<button class="u-btn t" data-act="'+k+'">'+ic(/centre/i.test(a.l)?'map-pin':/family said/i.test(a.l)?'reply':/call/i.test(a.l)?'phone':/pass|assign/i.test(a.l)?'user-round-plus':'check')+a.l+'</button>':'').join('');
 const tpls=i.reply?SAVED.filter(t=>!t.for||t.for===i.reply.purpose).concat(SAVED.filter(t=>t.for&&t.for!==i.reply.purpose)):[];
 const facts=i.facts.filter(f=>!/known/i.test(f[0]));
 const known=(i.facts.find(f=>/known/i.test(f[0]))||[,''])[1];
 const enter=S.enter;S.enter=false;
 return '<aside class="panel'+(enter?' enter':'')+(S.full?' full':'')+'" aria-label="'+esc(i.title)+'">'+
 '<div class="pn-b">'+
 (S.pv==='thread'?
  '<header class="pn-top th-top"><button class="ap-btn" data-a="details" aria-label="Back to details" title="Back to details">'+ic('arrow-left')+'</button><div class="pn-tt"><h2>'+esc(i.reply?i.reply.to:i.who)+'</h2><p>'+esc(i.title)+'</p></div><button class="ap-btn" data-a="expand" aria-pressed="'+!!S.full+'" aria-label="'+(S.full?'Back to side panel':'Expand to full page')+'">'+ic(S.full?'minimize-2':'maximize-2')+'</button><button class="ap-btn" data-a="closePanel" aria-label="Close">'+ic('x')+'</button></header>'+
  '<div class="th-meta"><span class="pill '+st[0]+'"><i></i>'+st[1]+'</span>'+(i.reply?'<span class="pill">'+ic('mail')+'By email</span>':'')+'<span class="th-n">'+(i.thread||[1]).length+' messages</span></div>'+
  '<ol class="thread th-list">'+(i.thread||[{who:i.who,at:i.at,body:i.body}]).map(m=>'<li class="msg'+(m.mine?' mine':'')+'"><span class="u-av mav">'+ini(m.who)+'</span><div class="mb"><div class="meta"><b>'+esc(m.mine?'You':m.who)+'</b><span>'+ago(m.at)+' ago'+(m.mine?' · emailed':'')+'</span></div><p>'+esc(m.body)+'</p></div></li>').join('')+'</ol>'
 :(
 '<header class="pn-top"><div class="pn-tt"><h2>'+esc(i.title)+'</h2><p>'+esc(i.who)+' · '+esc(i.kind)+' · '+ago(i.at)+' ago</p></div><button class="ap-btn" data-a="expand" aria-pressed="'+!!S.full+'" aria-label="'+(S.full?'Back to side panel':'Expand to full page')+'" title="'+(S.full?'Back to side panel':'Expand to full page')+'">'+ic(S.full?'minimize-2':'maximize-2')+'</button><button class="ap-btn" data-a="closePanel" aria-label="Close">'+ic('x')+'</button></header>'+
 '<div class="pn-pills"><span class="pill '+st[0]+'"><i></i>'+st[1]+'</span><span class="pill">'+ic(i.icon)+esc(i.kind)+'</span>'+(known?'<span class="pill">'+ic('user-round')+esc(known)+'</span>':'')+'</div>'+
 (i.note?'<div class="u-banner '+(i.urgent?'bad':'wait')+'">'+ic(i.urgent?'triangle-alert':'info')+'<span>'+esc(i.note)+'</span></div>':'')+
 (quick?'<div class="pn-q">'+quick+'</div>':'')+
 (facts.length?'<section class="gc"><div class="gc-h"><b>Details</b></div>'+facts.map(f=>'<div class="gc-r"><small>'+esc(f[0])+'</small><span>'+esc(f[1])+'</span></div>').join('')+'</section>':'')+
 (i.reply||i.thread?(()=>{const th=i.thread||[{who:i.who,at:i.at,body:i.body}],last=th[th.length-1];return '<button class="gc conv-pv" data-a="thread" aria-label="Open the conversation with '+esc(i.who)+'"><div class="gc-h"><b>Conversation</b><span class="cnt">'+th.length+'</span>'+(i.reply?'<span class="scope">'+ic('mail')+'By email</span>':'')+'</div><div class="pv-m"><span class="u-av mav">'+ini(last.mine?ME.name:last.who)+'</span><span class="pv-t"><span class="meta"><b>'+esc(last.mine?'You':last.who)+'</b><span>'+ago(last.at)+' ago</span></span><span class="pv-b">'+esc(last.body)+'</span></span></div><div class="pv-f"><span>'+(last.mine?'Waiting for '+esc(i.reply?i.reply.first:i.who):'Waiting for your reply')+'</span><span class="pv-go">Open conversation'+ic('arrow-right')+'</span></div></button>'})():'')+
 (i.related&&i.related.length?'<section class="gc"><div class="gc-h"><b>Also waiting from this family</b></div>'+(i.relTip?'<p class="pn-tip">'+ic('lightbulb')+esc(i.relTip)+'</p>':'')+i.related.map(r=>'<a class="gc-link" data-open="'+r.id+'">'+ic('heart-handshake')+'<span><b>'+esc(r.t)+'</b><small>'+esc(r.s)+'</small></span>'+ic('chevron-right')+'</a>').join('')+'</section>':'')+
 ''))+'</div>'+
 '<footer class="pn-f">'+(!note&&prim?'<div class="pn-row dec">'+prim+'</div>':'')+
 (composing?'<div class="cmp'+(S.err?' bad':'')+'">'+(note?'<div class="cmp-h"><b>'+esc(note.l)+'</b><span>'+esc(note.note.help)+'</span><button class="lk sm" data-a="cancelNote">Cancel</button></div>':'')+
  '<div class="cmp-box">'+(S.mode==='reply'?'<span class="tpl"><button class="r" data-a="tpl" aria-label="Saved replies" aria-expanded="'+!!S.tpl+'" title="Saved replies">'+ic('zap')+'</button>'+(S.tpl?'<div class="menu" role="menu">'+tpls.map(t=>'<button role="menuitem" data-tpl="'+SAVED.indexOf(t)+'"><span>'+t.l+'</span>'+(t.for&&t.for===i.reply.purpose?'<span class="u-tag ok">Suggested</span>':'')+'</button>').join('')+'</div>':'')+'</span>':'')+
  '<textarea id="ibta" rows="1" placeholder="'+(note?esc(note.note.l):'Reply to '+esc(i.reply.first)+'…')+'" aria-label="'+(note?esc(note.note.l):'Reply to '+esc(i.reply.to))+'"'+(S.err?' aria-invalid="true" aria-describedby="ibta-err"':'')+'>'+esc(S.text)+'</textarea>'+
  (note?'<button class="r k" data-a="submit" aria-label="'+esc(note.l)+'" title="'+esc(note.l)+'">'+ic('check')+'</button>':'<button class="r k" data-a="send" aria-label="Send" title="Send · ⌘↵"'+(S.text.trim()?'':' aria-disabled="true"')+'>'+ic('arrow-up')+'</button>')+'</div>'+
  (S.err?'<p class="cmp-err" id="ibta-err">'+ic('circle-alert')+esc(S.err)+'</p>':'<p class="cmp-hint">'+(note?'Saved to the record':'Emailed to '+esc(i.reply.to)+' and kept on the record'+(S.text?' · draft saved':''))+'<span class="sp"></span>'+(note?'':'<button class="lk sm" data-a="sendClose">Send and close</button>')+'<kbd>⌘</kbd><kbd>↵</kbd></p>')+'</div>':'')+
 '</footer>'+
 '<div class="pn-keys"><kbd>J</kbd><kbd>K</kbd> Move <kbd>1</kbd> Decide'+(i.reply?' <kbd>R</kbd> Reply':'')+' <kbd>Esc</kbd> Close</div></aside>';
}
function settings(sub){S.setSub=sub;const t=(SETTINGS_NAV.flatMap(g=>g[1]).find(x=>x[0]===sub)||['','General'])[1];
 shell('settings',['Settings',t],'<div class="pg narrow">'+head(t,'<button class="u-btn sm">Save changes</button>')+
 '<section class="card"><dl class="fx form">'+[['Academy name','MAM Academy','The name families see on letters and receipts.'],['Centre','Lagos · main centre','Where classes and records belong by default.'],['Time zone','Lagos (UTC+01:00)','Every time in the console uses this.'],['Currency','Naira (₦)','Invoices are issued in this currency.']].map(r=>'<div><dt><b>'+r[0]+'</b><small>'+r[2]+'</small></dt><dd><span class="u-field"><span class="in">'+esc(r[1])+'</span></span></dd></div>').join('')+'</dl></section></div>');}
function soon(p){const lab=labelOf(p);shell(p,[labelOf(areaOf(p)),lab].filter((v,k,a)=>a.indexOf(v)===k),'<div class="pg">'+head(lab,'<button class="u-btn sm">'+ic('plus')+'New</button>')+'<section class="card"><div class="u-empty"><div class="art">'+ic('layout-list')+'</div><h2>'+esc(lab)+' comes next</h2><p>Built on the same page as Inbox: search, filters, a table and the side panel.</p></div></section></div>')}

/* ── Inbox (the NGG model) ── */
function visible(){
 let a=items.filter(i=>S.view==='all'||i.cat===S.view);
 if(S.chip==='unread')a=a.filter(i=>i.unread);
 if(S.chip==='overdue')a=a.filter(i=>slaOf(i)==='bad');
 if(S.chip==='reply')a=a.filter(i=>i.reply);
 if(F.kinds.length)a=a.filter(i=>F.kinds.includes(i.cat));
 if(F.family)a=a.filter(i=>famOf(i.who)===F.family);
 if(F.assignee.length)a=a.filter(i=>F.assignee.includes(i.assignee||'none'));
 if(F.promise)a=a.filter(i=>F.promise==='late'?slaOf(i)==='bad':F.promise==='soon'?slaOf(i)==='warn':!slaOf(i));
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
function bulkActs(){const p=items.filter(i=>S.picked.has(i.id));if(!p.length)return[];if(p.every(i=>i.actions.some(a=>a.l==='Mark done')))return['Mark done'];if(p.every(i=>i.cat==='photos'))return['Approve photos'];return[]}

/* ── actions ── */
function toast(msg,undo){const t=$('#toast');$('#tmsg').textContent=msg;const u=$('#tundo');u.hidden=!undo;u.onclick=()=>{undo&&undo();t.classList.remove('on')};t.classList.add('on');clearTimeout(toast.h);toast.h=setTimeout(()=>t.classList.remove('on'),undo?8000:4000)}
function openItem(id,keepView){S.enter=!S.sel&&document.documentElement.dataset.input!=='key';S.sel=id;if(!keepView)S.pv=null;const i=items.find(x=>x.id===id);if(i){i.unread=false;S.mode=i.reply?'reply':null;S.text=i.reply?(draftGet(id)||''):'';S.err='';S.tpl=false}render()}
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
 S.scrollEnd=true;S.focusTa=!close;if(close){resolve(i,{l:'Send and close',done:'Reply emailed to '+i.reply.to+'; item closed'})}else{render();toast('Reply emailed to '+i.reply.to)}
}

/* ── router + events ── */
function render(){_render();if(window.lucide)lucide.createIcons({attrs:{class:'ac-ico'}})}
function _render(){
 const h=location.hash.slice(1)||'overview',[area,sub]=h.split('/');
 if(area==='inbox'){if(sub&&VIEWS.some(v=>v[0]===sub)&&S.view!==sub){S.view=sub;S.sel=null}inbox()}
 else if(area==='settings')settings(sub||'general'); else if(SUB2COLL[area])collection(SUB2COLL[area]); else if(area==='overview'||!area)overview(); else soon(area);
}
addEventListener('hashchange',()=>{OPEN_SEC=null;render()});
document.addEventListener('scroll',e=>{const b=e.target;if(b.classList&&b.classList.contains('cf-body'))b.classList.toggle('scrolled',b.scrollTop>0)},true);
document.addEventListener('click',e=>{
 const tg=e.target.closest('[data-tog]');if(tg){const k=tg.dataset.tog;OPEN_SEC=tg.getAttribute('aria-expanded')==='true'?'':k;if(S.mini){S.mini=false}render();return}
 const t=e.target.closest('[data-view],[data-chip],[data-open],[data-pick],[data-act],[data-a],[data-tpl],[data-bulk],#openK,#openAsk');if(!t)return;
 if(t.dataset.pick){e.stopPropagation();const id=t.dataset.pick;S.picked.has(id)?S.picked.delete(id):S.picked.add(id);render();return}
 if(t.dataset.view){S.view=t.dataset.view;S.sel=null;S.picked.clear();location.hash='inbox/'+S.view;return}
 if(t.dataset.chip){S.chip=t.dataset.chip;render();return}
 if(t.dataset.open){if(location.hash.indexOf('#inbox')!==0){location.hash='inbox'}openItem(t.dataset.open);return}
 if(t.dataset.act!=null){choose(+t.dataset.act);return}
 if(t.dataset.tpl!=null){const i=items.find(x=>x.id===S.sel),tp=SAVED[+t.dataset.tpl];S.text=tp.t.replace('{first}',i.reply.first).replace(/\{child\}/g,i.reply.child||'your child').replace('{me}',ME.first);S.tpl=false;S.focusTa=true;draftSet(i.id,S.text);render();return}
 if(t.dataset.bulk){const p=items.filter(i=>S.picked.has(i.id));p.forEach(i=>{items.splice(items.indexOf(i),1);S.handled++});S.picked.clear();S.sel=null;render();toast(pl(p.length,'item')+' '+(t.dataset.bulk==='Mark done'?'marked done':'approved'));return}
 const a=t.dataset.a;
 if(a==='thread'){S.pv='thread';S.scrollEnd=true;S.focusTa=true;render();return}
 if(a==='details'){S.pv=null;render();return}
 if(a==='closePanel'){S.sel=null;S.full=false;render();return}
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
 if(e.key==='Escape'&&S.sel&&S.pv==='thread'&&!/INPUT|TEXTAREA/.test(document.activeElement.tagName)){S.pv=null;render();return}
 if(e.key==='Escape'&&S.sel&&S.full&&!/INPUT|TEXTAREA/.test(document.activeElement.tagName)){setFull(false);return}
 if(e.key==='Escape'&&S.sel&&!/INPUT|TEXTAREA/.test(document.activeElement.tagName)){S.sel=null;render();return}
 if(typing||e.metaKey||e.ctrlKey||e.altKey)return;
 if(!location.hash.startsWith('#inbox'))return;
 const vis=visible(),ix=vis.findIndex(i=>i.id===S.sel);
 if(e.key==='j'||e.key==='k'){e.preventDefault();const n=vis[Math.max(0,Math.min(vis.length-1,ix+(e.key==='j'?1:-1)))]||vis[0];if(n)openItem(n.id);document.querySelector('.ib-row.on')?.scrollIntoView({block:'nearest'});return}
 if(e.key==='s'){e.preventDefault();$('#ibq')?.focus();return}
 const sel=items.find(i=>i.id===S.sel);if(!sel)return;
 if(e.key==='x'){S.picked.has(sel.id)?S.picked.delete(sel.id):S.picked.add(sel.id);render();return}
 if(e.key==='r'&&sel.reply){e.preventDefault();S.pv='thread';S.focusTa=true;S.scrollEnd=true;render();return}
 if(e.key==='e'){const k=sel.actions.findIndex(a=>a.l==='Mark done');if(k>-1)choose(k);return}
 if(/^[1-9]$/.test(e.key)){const k=+e.key-1;if(sel.actions[k]){e.preventDefault();choose(k)}}
});
render();
window.__mam={S,items,openItem,get D(){return D},get STU(){return STU}};
})();
