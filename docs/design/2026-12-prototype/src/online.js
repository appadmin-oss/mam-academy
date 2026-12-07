/* ── Online students, learning from NGG Online (cr-tab-members "online": one screen runs the online programme) and
   mam-academy (online classes have no room; each online session gets its link automatically; Lagos time):
   · A home centre: MAM Online. Online students belong to it, not to "Online" as free text.
   · Attendance is joining: a student who presses Join while the session is on is present (NGG rule). The record
     shows when they joined and left; "missed the last session" is a flag.
   · Fee standing is shown (up to date · due · owing · plan agreed) but lessons never pause: MAM’s rule is that
     money is never leverage.
   · One Online page under Classes: online students (classes, teacher, owing, access, last session, active this
     week) and the live classes (when in Lagos, teacher, how many came last time, recording, where the group is).
   · Every time an online family sees is in their own time zone as well as Lagos.  ── */
CENTRES.push(['online','MAM Online','Students joining live online classes']);
D.fams.forEach(f=>{if(f.centre==='Online')f.centre='MAM Online'});
R.A.forEach(a=>{if(a.centre==='Online'||a.mode==='Online')a.centre='MAM Online'});
const TOBI=R.A.find(a=>a.id==='a2');if(TOBI){TOBI.school='St Paul’s Way Trust';TOBI.cls='Year 8';TOBI.address='Bow, London';TOBI.lga='Tower Hamlets';TOBI.state='London';TOBI.p1[2]='+447700900456';TOBI.centre='MAM Online'}
/* more online students so the page means something */
D.fams.push({id:'f11',name:'Mensah family',sur:'Mensah',guardian:'Akosua Mensah',phone:'+233244000111',kids:['Kofi'],owed:40,centre:'MAM Online'},{id:'f12',name:'Ike family',sur:'Ike',guardian:'Obinna Ike',phone:'+17135550142',kids:['Ada'],owed:120,centre:'MAM Online'});
STU.push(
 {id:'sf110',name:'Kofi Mensah',first:'Kofi',fam:'f11',classes:['k9'],att:82,owed:40,status:'active',no:'MAM-0352',dob:'2013-02-17',rating:'watch',prog:'Saturday academy',joined:'2025-09-13',inst:['Violin'],grade:'Grade 2',teacher:'Mr Tunde Bello',school:'Ghana International School',medical:'None',collect:['Akosua Mensah'],consent:{photos:true,web:false,perform:true},card:'MAM-0352 · digital',portal:true,notes:'',scope:'full',mastery:[['Technique',64],['Reading',70],['Theory',58],['Performance',61]],online:true,tz:{city:'Accra',off:-1},cur:'USD',access:{state:'grace',hoursLeft:36},agr:'Signed'},
 {id:'sf120',name:'Ada Ike',first:'Ada',fam:'f12',classes:['k8'],att:64,owed:120,status:'active',no:'MAM-0359',dob:'2012-06-30',rating:'at_risk',prog:'Exam preparation',joined:'2025-01-11',inst:['Piano'],grade:'Grade 4',teacher:'Mrs Adaeze Nnaji',school:'Bellaire High School',medical:'None',collect:['Obinna Ike'],consent:{photos:true,web:true,perform:true},card:'MAM-0359 · digital',portal:true,notes:'Family travels often; check before marking absent.',scope:'full',mastery:[['Technique',74],['Reading',80],['Theory',69],['Performance',72]],online:true,tz:{city:'Houston',off:-7},cur:'USD',access:{state:'paused',daysUnpaid:9},agr:'Signed'});
STU.forEach(s=>{if(s.online){s.access=s.access||{state:'ok'};s.cur=s.cur||'USD';const f=famById(s.fam);if(f)f.centre='MAM Online'}});
/* MAM rule (PRODUCT.md): money is never leverage — nothing about a child's lessons waits on a fee. So online access is never paused;
   what we show is the fee standing, and the action is a conversation or a plan. */
const ACC=s=>{const a=s.access||{state:'ok'};return a.state==='ok'?['ok','Up to date']:a.state==='plan'?['','Plan agreed · '+a.until]:a.state==='grace'?['wait','Due · '+Math.ceil(a.hoursLeft/24)+' d']:['wait','Owing · '+a.daysUnpaid+' days']};
const lastSession=s=>s.att<70?{came:false,t:'Missed'}:{came:true,t:'Joined 15:02 · left 15:58'};
const moneyS=(s,n)=>s.cur==='USD'?'$'+n:naira(n);
/* live classes: link, last time, recording, where the group is */
D.classes.forEach(c=>{if(c.mode!=='onsite'){c.link='meet.mamacademy.ng/'+c.id;c.last={came:Math.max(1,c.n-1),for:c.n,rec:c.id!=='k9'};c.lesson={t:c.id==='k8'?'Minuet in G · bars 1–16':'Scales and arpeggios',done:6,of:12}}});
const memBriefO=COLL.members.brief;COLL.members.brief=r=>{const b=memBriefO(r);if(!r.online)return b;const acc=ACC(r),ls=lastSession(r);
 b.pills=b.pills.filter(x=>!/Online/.test(x)).concat(['<span class="pill"><i data-lucide="globe"></i>MAM Online · '+(r.tz?r.tz.city:'')+'</span>',dot(...acc).replace('<span class="sd','<span class="pill')]);
 b.stats=[['Attendance',r.att+'%',r.att<75?'bad':''],['Balance',r.owed?moneyS(r,r.owed):'Paid up',r.owed?'bad':''],['Last session',ls.came?'Joined':'Missed',ls.came?'':'bad']];
 if(r.access&&r.access.state!=='ok')b.alert=['wait',r.access.state==='plan'?'Payment plan agreed. Lessons carry on as normal.':moneyS(r,r.owed)+' owing. Lessons carry on: nothing about a child’s lessons waits on a fee.'];
 b.sections=b.sections.map(s=>s.h==='Parent or guardian'?Object.assign({},s,{rows:s.rows.map(x=>x[0]==='Phone'?['Phone',mask(famById(r.fam).phone)+' · '+(r.tz?r.tz.city:'')]:x)}):s);
 return b};
const memPanelO=COLL.members.panel;COLL.members.panel=r=>{const p=memPanelO(r);if(!r.online)return p;const acc=ACC(r);
 p.pills=p.pills.filter(x=>!/Online/.test(x)).concat(['<span class="pill"><i data-lucide="globe"></i>MAM Online · '+(r.tz?r.tz.city:'')+'</span>',dot(...acc)]);
 p.sub=r.no+' · '+r.prog+' · MAM Online';
 if(r.access&&r.access.state!=='ok')p.notes.unshift(['wait',r.access.state==='plan'?'Payment plan agreed · lessons carry on as normal':moneyS(r,r.owed)+' owing for '+(r.access.daysUnpaid||1)+' days. Lessons carry on: nothing about a child’s lessons waits on a fee.']);
 p.notes=p.notes.map(n=>/overdue on/.test(n[1])?[n[0],moneyS(r,r.owed)+' overdue on '+famById(r.fam).name+'.']:n);
 p.kpis=p.kpis.map(k=>k[0]==='Balance'?['Balance',r.owed?moneyS(r,r.owed):'$0',r.owed?'bad':'']:k);
 const b0=p.body;p.body=t=>{if(t==='attendance'){const k=clsById(r.classes[0]);const rows=ATT_DAYS(r.att).map(x=>[D.fd(x.t),k.name,x.st==='absent'?'—':(x.st==='late'?'15:09':'15:01')+' Lagos · '+localTime({tz:r.tz},{hour:15}),x.st==='absent'?dot('bad','Didn’t join'):x.st==='late'?dot('wait','Joined late'):dot('ok','Joined')]);
   return [{h:'The last 8 sessions',sub:'Online: joining the session while it’s on is attendance',table:{cols:['Date','Class','Joined','Mark'],rows}},{h:'Live classes',list:[{i:'video',t:'Class link',s:k.link+' · the same link every week'},{i:'shield-check',t:'Access: '+acc[1],s:'Follows fees, with a 48-hour grace period'}]}]}
  return b0(t)};
 p.actions=(r.owed&&!(r.access&&r.access.state==='plan')?[['Offer a payment plan','calendar-range',1]]:[]).concat(p.actions);return p};
window.addEventListener('click',e=>{const b=e.target.closest('[data-cact="Offer a payment plan"]');if(!b||curColl()!=='members')return;const s=STU.find(x=>x.id===cs('members').sel);e.preventDefault();e.stopImmediatePropagation();
 Modal.open({title:'Offer '+famById(s.fam).guardian.split(' ')[0]+' a payment plan',sub:moneyS(s,s.owed)+' owing · lessons carry on either way',fields:[{id:'n',l:'Instalments',type:'select',req:1,v:'3',opts:[['2','2 monthly payments'],['3','3 monthly payments']]},{id:'msg',l:'Message to the family',type:'textarea',req:1,v:'Hello '+famById(s.fam).guardian.split(' ')[0]+',\n\nWe can split the '+moneyS(s,s.owed)+' into monthly payments if that helps. '+s.first+'’s classes carry on as normal either way.\n\n'+ME.first}],submit:'Send the offer',onSave:v=>{const was=s.access;s.access={state:'plan',until:v.n+' payments'};render();toast('Plan offered to the family · '+s.name,()=>{s.access=was;render()})}})},true);
/* the Online page */
NAV[1][1][2][3].subs.push(['online','Online']);
COLL.online={area:'Classes',title:'Online',search:'Search online students…',rows:()=>STU.filter(s=>s.online),
 actions:'<button class="lk" data-onlinesettings><i data-lucide="settings-2"></i>Session settings</button>',
 stats:()=>{const o=STU.filter(s=>s.online);return [['Online students',String(o.length),o.filter(s=>lastSession(s).came).length+' joined last session',''],['Owing',String(o.filter(s=>s.owed).length),o.filter(s=>s.owed).length+' · lessons carry on',o.some(s=>s.access&&s.access.state==='paused')?'bad':''],['Live classes',String(D.classes.filter(c=>c.mode!=='onsite').length),D.classes.filter(c=>c.mode!=='onsite'&&c.last&&!c.last.rec).length+' without last recording','']]},
 tabs:[['all','Students','users',()=>true],['owing','Owing','wallet',r=>r.owed>0],['missed','Missed last session','video-off',r=>!lastSession(r).came],['start','Getting started','clipboard-list',r=>r.status==='registering']],
 chips:[['tz','Joins from',r=>r.tz?r.tz.city:''],['cls','Live class',r=>r.classes.map(c=>clsById(c).name)],['acc','Access',r=>ACC(r)[1].split(' ·')[0]]],
 sorts:[['name','Name A–Z',(a,b)=>a.name.localeCompare(b.name)],['owed','Most owed',(a,b)=>b.owed-a.owed]],text:r=>r.name+' '+(r.tz?r.tz.city:''),
 cols:[['Student',r=>avt(r.name,r.no+' · '+(r.tz?r.tz.city:''))],['Live class',r=>{const k=clsById(r.classes[0]);return '<span class="kind">'+k.name+'</span><small class="sub2">'+k.day+' '+String(k.hour).padStart(2,'0')+':00 Lagos · '+localTime({tz:r.tz},k)+'</small>'},'opt'],
  ['Last session',r=>{const ls=lastSession(r);return ls.came?dot('ok','Joined'):dot('bad','Missed')}],['Access',r=>dot(...ACC(r)),'opt'],['Owing',r=>r.owed?'<span class="age bad">'+moneyS(r,r.owed)+'</span>':'<span class="age muted">—</span>','r']],
 panel:r=>COLL.members.panel(r),brief:null};
COLL.online.brief=r=>COLL.members.brief(r);
SUB2COLL.online='online';
window.addEventListener('click',e=>{if(curColl()!=='online')return;const b=e.target.closest('[data-fullrec]');if(!b)return;e.preventDefault();e.stopImmediatePropagation();location.hash='members/'+cs('online').sel},true);
document.addEventListener('click',e=>{if(!e.target.closest('[data-onlinesettings]'))return;e.preventDefault();e.stopPropagation();
 Modal.open({title:'The online sessions',sub:'Applies to every online and hybrid class',fields:[{id:'link',l:'Class links',type:'select',req:1,v:'meet',opts:[['meet','Google Meet, made for each session'],['own','The teacher’s own link']]},{id:'rec',l:'Recordings',type:'select',req:1,v:'30',opts:[['30','Kept for the class for 30 days'],['0','Not recorded']]},{id:'tz',l:'Show times to families in',type:'select',req:1,v:'both',opts:[['both','Their time and Lagos time'],['local','Their time only']]}],submit:'Save',onSave:()=>toast('Online settings saved')})},true);
/* classes: online and hybrid detail */
COLL.classes.tabs.push(['onl','Online & hybrid','globe',r=>r.mode!=='onsite']);
const clsPanelO=COLL.classes.panel;COLL.classes.panel=r=>{const p=clsPanelO(r);if(r.mode==='onsite')return p;
 p.sub=r.day+' '+String(r.hour).padStart(2,'0')+':00 Lagos · '+(r.mode==='hybrid'?'Hall and online':'Online')+' · '+r.teacher;
 p.pills=(p.pills||[]).concat(['<span class="pill"><i data-lucide="globe"></i>'+(r.mode==='hybrid'?'Hybrid':'Online')+'</span>']);
 p.groups=[{h:'Live',rows:[['Link',r.link+' · made automatically'],['Last time',r.last.came+' of '+r.last.for+' joined'],['Recording',r.last.rec?'Added':'Not added yet'],['Where the group is',r.lesson.t+' · '+r.lesson.done+' of '+r.lesson.of]]}].concat(p.groups||[]);
 if(!r.last.rec)p.note=['wait','No recording of the last session yet. The teacher can add it, or you can here.'];
 p.actions=[['Add the recording','video',1],['Message families','message-circle'],['Open the class link','external-link']];return p};
