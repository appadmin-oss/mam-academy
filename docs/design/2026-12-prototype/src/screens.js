/* ── Chrome. Sidebar: Cloudflare's dashboard sidebar, as in its current product (sub-items indented under an
      open item, chevrons at the right, sentence-case group labels, an outlined "New" badge, a footer holding only
      the collapse control). Everything right of it: the ElevenLabs API platform's chrome and page anatomy
      (top bar with breadcrumbs and quiet outlined buttons; page title with actions; underline tabs with icons;
      a toolbar of search, segmented filter and buttons; "+ filter" chips; content in bordered cards; a side panel).
      Drawn with the approved MAM portal components (u-btn, u-chip, u-tag, u-n, ap-seg, u-field, u-av, u-banner,
      u-sheet) and the portals' Lucide outline icons. Icon principle (ElevenLabs): every nav item, tab and
      control carries one small monochrome icon; colour is kept for status and for the amber "needs you" count. ── */
const NAV=[
 [null,[['overview','Home','house'],['inbox','Inbox','inbox',{subs:'views'}],['ask','Ask','sparkles',{badge:'New'}]]],
 ['Academy',[['admissions','Admissions','user-plus',{subs:[['admissions','Applications'],['auditions','Auditions'],['letters','Letters'],['bursaries','Bursaries']]}],
   ['people','People','users',{subs:[['members','Students'],['families','Families'],['staff','Staff']]}],
   ['classes','Classes','music',{subs:[['classes','Classes'],['timetable','Timetable'],['attendance','Attendance'],['recitals','Recitals']]}]]],
 ['Finance',[['money','Money','wallet',{subs:[['invoices','Invoices'],['payments','Payments'],['staffpay','Staff pay'],['prices','Price books']]}]]],
 ['Oversight',[['reports','Reports','chart-no-axes-column'],['compliance','Compliance','shield-check',{subs:[['safeguarding','Safeguarding'],['vetting','Vetting'],['data','Data protection'],['audit','Audit log']]}]]],
 ['Manage academy',[['settings','Settings','sliders-horizontal']]],
];
const SETTINGS_NAV=[['Academy',[['general','General','building-2'],['centres','Centres','map-pin'],['terms','Terms and dates','calendar-days'],['prices','Price books','tag']]],['People and access',[['team','Team and access','key-round'],['roles','Roles','users']]],['Connections',[['integrations','Integrations','plug'],['email','Email and WhatsApp','message-circle']]],['Records',[['audit','Audit log','scroll-text'],['data','Data protection','lock']]]];
const OPEN=JSON.parse(localStorage.getItem('mam.nav.open')||'{"inbox":true}');
const ic=(n,c)=>'<i data-lucide="'+n+'"'+(c?' class="'+c+'"':'')+'></i>';
const areaOf=p=>{for(const g of NAV)for(const x of g[1]){if(x[0]===p)return x[0];if(x[3]&&Array.isArray(x[3].subs)&&x[3].subs.some(s=>s[0]===p))return x[0]}return p};
const labelOf=p=>{for(const g of NAV)for(const x of g[1]){if(x[0]===p)return x[1];if(x[3]&&Array.isArray(x[3].subs)){const f=x[3].subs.find(z=>z[0]===p);if(f)return f[1]}}return p};

function sidebar(page,sub){
 const n=items.length,counts={};VIEWS.forEach(v=>counts[v[0]]=v[0]==='all'?n:items.filter(i=>i.cat===v[0]).length);
 const area=areaOf(page);
 let h='<aside class="cf'+(S.mini?' mini':'')+'" aria-label="Console"><div class="cf-head"><button class="cf-acct" title="Switch centre"><img src="assets/mam-logo.png" alt=""><span class="t"><b>MAM Academy</b><small>Lagos · main centre</small></span>'+ic('chevrons-up-down','cf-cv')+'</button></div>';
 h+='<div class="cf-body">';
 if(page==='settings'){
  h+='<div class="cf-g"><a class="cf-i" href="#overview">'+ic('arrow-left')+'<span class="t">Back</span></a></div>'+
     SETTINGS_NAV.map(g=>'<div class="cf-g"><div class="cf-l">'+g[0]+'</div>'+g[1].map(x=>'<a class="cf-i'+(x[0]===sub?' on':'')+'" href="#settings/'+x[0]+'"'+(x[0]===sub?' aria-current="page"':'')+' title="'+x[1]+'">'+ic(x[2])+'<span class="t">'+x[1]+'</span></a>').join('')+'</div>').join('');
 } else {
  h+='<div class="cf-g"><button class="cf-i cf-q" id="openK" title="Quick search">'+ic('search')+'<span class="t">Quick search…</span><kbd class="t">⌘K</kbd></button></div>';
  h+=NAV.map(g=>'<div class="cf-g">'+(g[0]?'<div class="cf-l">'+g[0]+'</div>':'')+g[1].map(x=>{
   const o=x[3]||{},has=!!o.subs,open=has&&!S.mini&&(OPEN[x[0]]??(x[0]===area)),on=x[0]===page&&!has;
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
 $('#app').innerHTML='<div class="cl"><div class="app">'+sidebar(page,S.setSub)+'<div class="main"><header class="bar"><button class="bar-ico" data-a="mini" aria-label="Toggle the sidebar">'+ic('panel-left')+'</button><nav class="crumbs" aria-label="You are here">'+crumbs.map((c,k)=>(k?ic('chevron-right','sep'):'')+(k===crumbs.length-1?'<b>'+esc(c)+'</b>':'<span>'+esc(c)+'</span>')).join('')+'</nav><span class="sp"></span>'+
  '<a class="qb" href="#">View site</a><a class="qb" href="#">Help</a><button class="qb" id="openAsk">'+ic('sparkles')+'Ask</button><button class="bar-ico bd" aria-label="Notifications">'+ic('bell')+'<span class="dot"></span></button><span class="u-av sm" title="'+ME.name+'">'+ini(ME.name)+'</span></header>'+
  '<div class="scroll">'+inner+'</div></div></div><div class="toast" id="toast" role="status">'+ic('circle-check')+'<span id="tmsg"></span><button id="tundo" hidden>Undo</button></div></div>';
}
/* page anatomy (ElevenLabs): title + actions, underline tabs with icons */
function head(title,actions,tabs){
 return '<div class="ph"><h1>'+esc(title)+'</h1><div class="ph-a">'+(actions||'')+'</div></div>'+
  (tabs?'<nav class="tabs" role="tablist">'+tabs.map(t=>'<a class="tab'+(t.on?' on':'')+'" role="tab" aria-selected="'+!!t.on+'" href="'+(t.href||'#')+'">'+ic(t.i)+t.l+(t.n!=null?'<span class="tn">'+t.n+'</span>':'')+'</a>').join('')+'</nav>':'');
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
 return '<table class="tb"><thead><tr><th class="c-st">Status</th><th>Item</th><th>From</th><th class="r">Waiting</th><th class="c-k"></th></tr></thead><tbody>'+
 list.map(i=>{const st=statusOf(i);return '<tr data-open="'+i.id+'" class="'+(S.sel===i.id?'on':'')+(i.unread?' un':'')+'"><td class="c-st"><span class="st '+st[0]+'"><i></i>'+st[1]+'</span></td><td><b>'+esc(i.title)+'</b><span class="kind">'+ic(i.icon)+esc(i.kind)+'</span></td><td><span class="who">'+ic('user-round')+esc(i.who)+'</span></td><td class="r"><span class="age '+(slaOf(i)==='bad'?'bad':'')+'">'+ago(i.at)+'</span></td><td class="c-k"><button class="kb" aria-label="More">'+ic('ellipsis')+'</button></td></tr>'}).join('')+'</tbody></table>';
}
function inbox(){
 const a=visible(),sel=items.find(i=>i.id===S.sel)||null;
 const vname=(VIEWS.find(v=>v[0]===S.view)||[,'All'])[1];
 const overdueN=items.filter(i=>(S.view==='all'||i.cat===S.view)&&slaOf(i)==='bad').length;
 const body='<div class="pg'+(sel?' with-panel':'')+'">'+head('Inbox','<a class="lk" href="#">'+ic('clock')+'Reply promises</a><button class="u-btn sm">'+ic('pen-line')+'New message</button>',
  [{l:'Waiting',i:'inbox',on:true,n:items.length,href:'#inbox/'+S.view},{l:'Done today',i:'circle-check',n:S.handled,href:'#inbox/'+S.view},{l:'Snoozed',i:'alarm-clock',n:0,href:'#inbox/'+S.view}])+
  '<div class="tools"><label class="u-field srch"><span class="in">'+ic('search')+'<input id="ibq" placeholder="Search people, invoices, applications…" value="'+esc(S.q)+'" aria-label="Search"><kbd>S</kbd></span></label>'+
  '<div class="ap-seg" data-n="4" role="group" aria-label="Show">'+[['all','All'],['unread','Unread'],['overdue','Overdue',overdueN],['reply','To reply']].map(c=>'<button data-chip="'+c[0]+'" class="'+(S.chip===c[0]?'on':'')+'" aria-pressed="'+(S.chip===c[0])+'">'+c[1]+(c[2]?' '+c[2]:'')+'</button>').join('')+'</div>'+
  '<label class="sel">'+ic('arrow-down-wide-narrow')+'<select id="ibsort" aria-label="Order"><option value="triage"'+(S.sort==='triage'?' selected':'')+'>Needs you first</option><option value="oldest"'+(S.sort==='oldest'?' selected':'')+'>Oldest first</option><option value="newest"'+(S.sort==='newest'?' selected':'')+'>Newest first</option></select></label></div>'+
  '<div class="u-chips adds">'+['Kind','Family','Assigned to','Centre','Promise'].map(c=>'<button class="u-chip sm">'+ic('plus')+c+'</button>').join('')+'</div>'+
  '<section class="card">'+(S.view!=='all'?'<div class="ch"><b>'+vname+'</b><span>'+pl(a.length,'item')+'</span></div>':'')+table(a)+'</section>'+
  '<p class="foot">'+ic('clock')+'Replies promised: messages 24 h · requests 48 h · applications 3 days.'+(S.handled?' '+pl(S.handled,'item')+' handled today.':'')+'</p></div>'+drawer(sel);
 shell('inbox',['Inbox',vname],body);
 const t=$('textarea#ibta');if(t&&S.focusTa){t.focus();t.setSelectionRange(t.value.length,t.value.length);S.focusTa=false}
}
/* the side panel: the portals' u-sheet, docked right (480px, DESIGN-BRIEF); J/K swap its content without animation */
function drawer(i){
 if(!i)return '';
 const s=slaOf(i),st=statusOf(i),note=typeof S.mode==='number'?i.actions[S.mode]:null,composing=S.mode==='reply'||note;
 const prim=i.actions.map((a,k)=>(a.note||a.tone==='primary')?'<button class="u-btn sm'+(a.tone==='primary'?'':/decline|refund/i.test(a.l)?' d':' s')+'" data-act="'+k+'">'+a.l+'<kbd>'+(k+1)+'</kbd></button>':'').join('');
 const quick=i.actions.map((a,k)=>(!a.note&&a.tone!=='primary')?'<button class="u-btn s sm" data-act="'+k+'">'+a.l+'</button>':'').join('');
 const tpls=i.reply?SAVED.filter(t=>!t.for||t.for===i.reply.purpose).concat(SAVED.filter(t=>t.for&&t.for!==i.reply.purpose)):[];
 return '<aside class="panel" aria-label="'+esc(i.title)+'"><header class="pn-h"><span class="st '+st[0]+'"><i></i>'+st[1]+'</span><span class="pn-k">'+ic(i.icon)+esc(i.kind)+' · waiting '+ago(i.at)+'</span><span class="sp"></span><button class="bar-ico" aria-label="Open full page">'+ic('maximize-2')+'</button><button class="bar-ico" data-a="closePanel" aria-label="Close">'+ic('x')+'</button></header>'+
 '<div class="pn-b"><h2>'+esc(i.title)+'</h2><div class="pn-who"><span class="u-av">'+ini(i.who)+'</span><span><b>'+esc(i.who)+'</b><small>'+esc((i.facts.find(f=>/known/i.test(f[0]))||[,''])[1]||i.kind)+'</small></span></div>'+
 (i.note?'<div class="u-banner '+(i.urgent?'bad':'wait')+'">'+ic(i.urgent?'triangle-alert':'info')+'<span>'+esc(i.note)+'</span></div>':'')+
 (quick?'<div class="pn-q">'+quick+'</div>':'')+
 '<dl class="kv">'+i.facts.filter(f=>!/known/i.test(f[0])).map(f=>'<div><dt>'+esc(f[0])+'</dt><dd>'+esc(f[1])+'</dd></div>').join('')+'</dl>'+
 '<div class="pn-lab">Conversation</div><ol class="thread">'+(i.thread||[{who:i.who,at:i.at,body:i.body}]).map(m=>'<li class="msg'+(m.mine?' mine':'')+'"><div class="meta"><b>'+esc(m.who)+'</b> · '+ago(m.at)+' ago'+(m.mine?' · emailed':'')+'</div><p>'+esc(m.body)+'</p></li>').join('')+'</ol>'+
 (i.related&&i.related.length?'<div class="pn-lab">Also waiting from this family</div>'+(i.relTip?'<p class="pn-tip">'+ic('lightbulb')+esc(i.relTip)+'</p>':'')+'<div class="u-group">'+i.related.map(r=>'<a class="u-row" data-open="'+r.id+'">'+ic('hand-heart')+'<span><b>'+esc(r.t)+'</b><small>'+esc(r.s)+'</small></span><span class="v">'+ic('chevron-right')+'</span></a>').join('')+'</div>':'')+
 '</div><footer class="pn-f">'+(composing?
  '<div class="pn-ch"><b>'+(note?esc(note.l):'Reply to '+esc(i.reply.to))+'</b><span>'+(note?esc(note.note.help):'Emailed and kept on the record')+'</span><span class="sp"></span>'+(S.mode==='reply'?'<span class="tpl"><button class="lk" data-a="tpl">'+ic('zap')+'Saved replies</button>'+(S.tpl?'<div class="menu" role="menu">'+tpls.map(t=>'<button role="menuitem" data-tpl="'+SAVED.indexOf(t)+'"><span>'+t.l+'</span>'+(t.for&&t.for===i.reply.purpose?'<span class="u-tag ok">Suggested</span>':'')+'</button>').join('')+'</div>':'')+'</span>':'<button class="lk" data-a="cancelNote">Cancel</button>')+'</div>'+
  '<div class="u-field"><textarea id="ibta" class="in" placeholder="'+(note?esc(note.note.help):'Write a reply…')+'" aria-label="'+(note?esc(note.note.l):'Reply')+'">'+esc(S.text)+'</textarea>'+(S.err?'<span class="hint err">'+ic('circle-alert')+esc(S.err)+'</span>':'')+'</div>'+
  '<div class="pn-row">'+(note?'<span class="sp"></span><button class="u-btn sm'+(/decline|refund/i.test(note.l)?' d':'')+'" data-a="submit">'+esc(note.l)+'</button>':'<span class="hint">'+(S.text?'Draft kept on this device · ':'')+'⌘↵ send</span><span class="sp"></span><button class="u-btn s sm" data-a="sendClose">Send and close</button><button class="u-btn sm" data-a="send">'+ic('send')+'Send</button>')+'</div>':'')+
 (!note&&prim?'<div class="pn-row dec">'+prim+'</div>':'')+'<div class="pn-keys"><kbd>J</kbd><kbd>K</kbd> move <kbd>X</kbd> select'+(i.reply?' <kbd>R</kbd> reply':'')+' <kbd>Esc</kbd> close</div></footer></aside>';
}
function settings(sub){S.setSub=sub;const t=(SETTINGS_NAV.flatMap(g=>g[1]).find(x=>x[0]===sub)||['','General'])[1];
 shell('settings',['Settings',t],'<div class="pg narrow">'+head(t,'<button class="u-btn sm">Save changes</button>')+
 '<section class="card"><dl class="kv form">'+[['Academy name','MAM Academy','The name families see on letters and receipts.'],['Centre','Lagos · main centre','Where classes and records belong by default.'],['Time zone','Lagos (UTC+01:00)','Every time in the console uses this.'],['Currency','Naira (₦)','Invoices are issued in this currency.']].map(r=>'<div><dt><b>'+r[0]+'</b><small>'+r[2]+'</small></dt><dd><span class="u-field"><span class="in">'+esc(r[1])+'</span></span></dd></div>').join('')+'</dl></section></div>');}
function soon(p){const lab=labelOf(p);shell(p,[labelOf(areaOf(p)),lab].filter((v,k,a)=>a.indexOf(v)===k),'<div class="pg">'+head(lab,'<button class="u-btn sm">'+ic('plus')+'New</button>')+'<section class="card"><div class="u-empty"><div class="art">'+ic('layout-list')+'</div><h2>'+esc(lab)+' comes next</h2><p>Built on the same page as Inbox: search, filters, a table and the side panel.</p></div></section></div>')}
