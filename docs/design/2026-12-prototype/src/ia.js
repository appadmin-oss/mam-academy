/* ── Structure and alerts.
   1. The console is regrouped around who and what the office works on, not around where pages were added:
      People (admissions, students and families, staff) · Teaching (classes, attendance, progress) · Money ·
      Safety and community · Reports · Settings. Every page keeps its address.
   2. One alert system, four levels and five forms, used the same way everywhere:
        levels  critical (a child's safety or a legal clock) · warning (needs someone soon) · info · success
        forms   global bar (critical only, across the app) · page alert · panel note · row status · toast
      Rules: say what happened and what to do, in that order; one primary action; critical can't be dismissed,
      only resolved; never more than one global bar (the rest are counted); no alert repeats what a badge says. ── */
NAV.length=0;
NAV.push(
 [null,[['overview','Home','house'],['inbox','Inbox','inbox',{subs:'views'}]]],
 ['People',[['admissions','Admissions','user-plus',{subs:[['admissions','Applications'],['auditions','Assessments'],['letters','Letters'],['bursaries','Bursaries'],['referrals','Referrals']]}],
  ['people','Students and families','users',{subs:[['members','Students'],['families','Families'],['links','Guardian links'],['idcards','ID cards']]}],
  ['staffg','Staff','id-card',{subs:[['staff','Staff'],['vetting','Vetting'],['accountability','Accountability'],['staffpay','Staff pay']]}]]],
 ['Teaching',[['classes','Classes','music',{subs:[['timetable','Timetable'],['classes','All classes'],['online','Online'],['enrolments','Enrolments'],['makeups','Make-ups'],['curriculum','Curriculum']]}],
  ['desks','Check-in','qr-code'],
  ['progress','Progress','stamp',{subs:[['reportsq','Termly reports'],['recitals','Recitals']]}]]],
 ['Money',[['money','Money','wallet',{subs:[['invoices','Invoices'],['payments','Payments'],['queries','Fee queries'],['plans','Payment plans'],['prices','Price books'],['store','Store']]}]]],
 ['Safety and community',[['safety','Safety','shield-check',{subs:[['safeguarding','Safeguarding'],['incidents','Incidents'],['data','Data protection'],['audit','Audit log']]}],['communityg','Community','messages-square',{subs:[['spaces','Posts'],['support','Support']]}]]],
 ['Insight',[['reportsg','Reports','chart-no-axes-column',{subs:[['reports','Overview'],['rep-attendance','Attendance'],['attendance','Registers'],['rep-money','Money'],['rep-admissions','Admissions']]}]]],
 ['',[['settings','Settings','sliders-horizontal']]]);
/* breadcrumbs follow the new groups */
Object.assign(CRUMB_TO,{People:'members',Teaching:'timetable',Money:'invoices','Safety and community':'safeguarding',Safety:'safeguarding'});
/* sections show a live count when something inside needs someone */
const SEC_N={admissions:()=>R.A.filter(a=>a.stage==='submitted').length,checkg:()=>deskNow().length,progress:()=>TREP.filter(r=>['submitted','moderating'].includes(r.st)).length,money:()=>QUERIES.filter(q=>q.st==='open').length+PAY.filter(t=>payState(t)==='claim').length,safety:()=>caseRows().filter(c=>c.st==='open'&&c.level==='High').length+INCIDENTS.filter(i=>!i.told).length,communityg:()=>POSTS.filter(p=>p.st==='reported'||p.st==='waiting').length};
const sidebarIA=sidebar;sidebar=function(page,sub){let h=sidebarIA(page,sub);Object.entries(SEC_N).forEach(([k,f])=>{const n=f();if(n)h=h.replace(new RegExp('(data-tog="'+k+'"[^>]*>(?:(?!</button>).)*?<span class="t">[^<]*</span>)'),'$1<span class="u-n t sec">'+n+'</span>')});return h};

/* ── the alert system ── */
const AL_ICON={critical:'octagon-alert',warning:'triangle-alert',info:'info',success:'circle-check'};
function alertBox(level,title,body,acts,opt){opt=opt||{};return '<div class="al al-'+level+(opt.compact?' compact':'')+'" role="'+(level==='critical'?'alert':'status')+'">'+ic(AL_ICON[level],'al-i')+'<div class="al-c">'+(title?'<b>'+esc(title)+'</b>':'')+(body?'<p>'+body+'</p>':'')+'</div>'+(acts&&acts.length?'<div class="al-a">'+acts.map((a,i)=>'<'+(a.href?'a href="'+a.href+'"':'button type="button"'+(a.data?' '+a.data:''))+' class="'+(i?'lk sm':'u-btn sm'+(level==='critical'?' danger':''))+'">'+esc(a.l)+'</'+(a.href?'a':'button')+'>').join('')+'</div>':'')+(level!=='critical'&&opt.dismiss?'<button class="ap-btn al-x" data-aldis="'+esc(opt.dismiss)+'" aria-label="Dismiss">'+ic('x')+'</button>':'')+'</div>'}
const AL_DIS=new Set();
/* the global bar: critical only, the most urgent first, the rest counted */
const CRIT=()=>[].concat(
 caseRows().filter(c=>c.st==='open'&&c.level==='High').map(c=>({id:'sg-'+c.id,t:'Safeguarding · '+c.child,b:c.what,href:'#safeguarding',l:'Open the case',go:()=>{cs('safeguarding').sel=c.id}})),
 BREACHES.filter(b=>!b.ndpc&&72-Math.round((NOW-b.at)/36e5)<=48).map(b=>({id:'br-'+b.id,t:(72-Math.round((NOW-b.at)/36e5))+' hours to decide on telling the NDPC',b:esc(b.what),href:'#data',l:'Decide now',go:()=>{cs('data').sel=b.id}})),
 deskNow().filter(x=>NOW-new Date(+endOf(x.s))>45*6e4).map(x=>({id:'col-'+x.id,t:x.name+' hasn’t been collected',b:x.s.cls.name+' ended at '+hh(x.s.hour+x.s.cls.dur)+'. Call '+(x.stu?famById(x.stu.fam).guardian:'the family')+' and keep '+x.name.split(' ')[0]+' at the desk.',href:'#checkin',l:'Open the check-in desk'})));
const shellAL=shell;shell=function(page,crumbs,inner){shellAL(page,crumbs,inner);if(portalOf())return;const L=CRIT();const bar=document.querySelector('.cl .bar');if(!bar||!L.length)return;const a=L[0];
 bar.insertAdjacentHTML('afterend','<div class="gbar" role="alert">'+ic('octagon-alert','al-i')+'<span><b>'+esc(a.t)+'</b> '+a.b+'</span>'+(L.length>1?'<button class="gbar-n" data-ddo="crit">+'+(L.length-1)+' more</button>':'')+'<a class="gbar-a" href="'+a.href+'" data-gbar="'+a.id+'">'+esc(a.l)+'</a></div>');if(window.lucide)lucide.createIcons({attrs:{class:'ac-ico'}})};
MENUS.crit=()=>({title:'Needs action now',width:380,items:CRIT().map(c=>({id:c.id,label:c.t,desc:c.b.replace(/<[^>]+>/g,''),icon:'octagon-alert'})),onPick:id=>{const c=CRIT().find(x=>x.id===id);c&&c.go&&c.go();location.hash=c.href.slice(1)}});
document.addEventListener('click',e=>{const g=e.target.closest('[data-gbar]');if(g){const c=CRIT().find(x=>x.id===g.dataset.gbar);c&&c.go&&c.go()}const d=e.target.closest('[data-aldis]');if(d){e.preventDefault();AL_DIS.add(d.dataset.aldis);keepScroll(render)}},true);
/* existing banners take the alert anatomy: levels mapped from their tone classes */
const shellAL2=shell;shell=function(page,crumbs,inner){shellAL2(page,crumbs,inner);document.querySelectorAll('.cl .u-banner').forEach(b=>{if(b.dataset.al)return;b.dataset.al=1;b.classList.add('al',b.classList.contains('bad')?'al-critical':b.classList.contains('wait')?'al-warning':b.classList.contains('ok')?'al-success':'al-info')})};

/* ── Alerts: the design, as a page (Settings → Design: alerts) ── */
SETTINGS_NAV.push(['Design',[['alerts','Alerts','bell-ring']]]);
SETP.alerts=()=>'<p class="pintro">How the console tells people something. Four levels, five forms, one set of rules. Every alert in the console follows this page.</p>'+
 '<section class="card dsn"><div class="ch"><b>Levels</b><span>Pick the lowest level that is true</span></div><div class="dsn-b">'+
  alertBox('critical','A child may be at risk','Mother reports an older student pushed Chidi after Violin 2. Ngozi Obi has been told. <b>Open the case and record what happens next.</b>',[{l:'Open the case'},{l:'Call the family'}])+
  alertBox('warning','3 hours left to decide on telling the NDPC','An invoice was emailed to the wrong family yesterday at 15:00.',[{l:'Decide now'}],{dismiss:'x1'})+
  alertBox('info','Reminders for INV-2043 are paused','The family queried it (FQ-12). They start again when the query is answered.',[],{dismiss:'x2'})+
  alertBox('success','INV-2043 paid','Checked against the statement by a second admin. The family now sees a receipt.',[{l:'Send receipt'}],{dismiss:'x3'})+'</div>'+
  '<table class="tb dsn-t"><thead><tr><th>Level</th><th>Use it when</th><th>Never for</th></tr></thead><tbody>'+
  [['Critical','A child’s safety, a legal deadline under 48 hours, a child not collected','Money, anything that can wait a day'],['Warning','Someone needs to act soon: a clock is running, a place will be lost, a check expires','Things that are merely unusual'],['Info','Context that changes what someone does next: a pause, a rule, where data came from','Repeating what the page already shows'],['Success','Confirming something that changed records, with undo when it can be undone','Every click: no news is good news']].map(r=>'<tr><td><b>'+r[0]+'</b></td><td>'+r[1]+'</td><td>'+r[2]+'</td></tr>').join('')+'</tbody></table></section>'+
 '<section class="card dsn"><div class="ch"><b>Forms</b><span>Where an alert appears</span></div><div class="dsn-b">'+
  '<div class="dsn-f"><span class="dsn-k">Global bar</span><div class="gbar demo">'+ic('octagon-alert','al-i')+'<span><b>Femi Bakare hasn’t been collected</b> Drums 1 ended at 15:00. Call Kunle Bakare.</span><button class="gbar-n">+1 more</button><a class="gbar-a">Open the front desk</a></div><small>Critical only. Under the top bar on every page until resolved. One at a time; others are counted.</small></div>'+
  '<div class="dsn-f"><span class="dsn-k">Page alert</span>'+alertBox('warning','2 registers need a correction','The desk signed in Tari Abbey twice on Saturday.',[{l:'Review'}],{compact:1})+'<small>Under the page title or tabs. About this page only. Dismissible unless critical.</small></div>'+
  '<div class="dsn-f"><span class="dsn-k">Panel note</span><p class="bf-alert wait">'+ic('info')+'<span>$120 owing. Lessons carry on: nothing about a child’s lessons waits on a fee.</span></p><small>Inside a record’s panel. About this one record.</small></div>'+
  '<div class="dsn-f"><span class="dsn-k">Row status</span><span>'+dot('bad','Overdue · 62 days')+' '+dot('wait','Claim · check the slip')+' '+dot('ok','Paid')+'</span><small>A dot and a few words in a list. Colour is never the only signal: the words say it.</small></div>'+
  '<div class="dsn-f"><span class="dsn-k">Toast</span><div class="toast demo on">'+ic('circle-check')+'<span>Applied to INV-2060 · receipt sent</span><button>Undo</button></div><small>Bottom of the screen for 6 seconds. Success only, with Undo where it can be undone. Never for errors.</small></div></div></section>'+
 '<section class="card dsn"><div class="ch"><b>Writing an alert</b></div><ul class="dsn-r">'+['Title: what happened, in plain words. “3 hours left to decide on telling the NDPC”, not “Compliance alert”.','Body: why it matters and what to do, in one or two sentences. Name the person or record.','One primary action that does the thing. A second, quieter action at most.','Critical alerts can’t be dismissed; they go away when the cause is resolved.','Don’t repeat a badge or a row status in an alert. Pick one place.','Errors in a form sit under the field that is wrong, not in a toast.'].map(r=>'<li>'+esc(r)+'</li>').join('')+'</ul></section>';
