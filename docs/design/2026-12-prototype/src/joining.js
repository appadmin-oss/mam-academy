/* ── From offer to first class, split at enrolment (one owner at each moment):
   · On the APPLICATION, "Confirm the place": deposit paid → agreement signed → enrol. The live rule: the place is
     confirmed only when the deposit is paid AND the agreement is signed, so Enrol waits for both. Enrolling closes
     the application as Enrolled; it leaves Admissions.
   · On the STUDENT, "Getting started": orientation → documents → ID card. Finishing it makes them a current student.
   · Agreements across everyone: an Agreement filter on Students, "Send agreements" for the missing ones (renewals,
     terms changes), so the old Agreements page isn't needed.
   · Online students (mam-academy has onsite / online / hybrid classes; an online class has no room, every online
     session gets its link automatically, tuition carries the online surcharge, fees can be in USD): offers list only
     online or hybrid classes and show the family's local time; getting started is a tech-check call (camera,
     microphone, connection, a parent in the room for under-18s), documents uploaded online and a digital ID card in
     the app — nothing to collect, so "Who can collect" becomes "Who's with them on calls".  ── */
ADM_SUBS.splice(ADM_SUBS.findIndex(s=>s[0]==='registration'),1);ADM_SUBS.splice(ADM_SUBS.findIndex(s=>s[0]==='agreements'),1);
delete SUB2COLL.registration;delete SUB2COLL.agreements;
/* online classes (no room; link made per session) and modes on every class */
D.classes.forEach(c=>c.mode=c.room==='Online'?'online':'onsite');
D.classes.push({id:'k8',name:'Piano 2 · Online',teacher:'Mrs Adaeze Nnaji',day:'Sat',hour:15,room:'Online',n:5,cap:8,att:90,mode:'online'},{id:'k9',name:'Violin 1 · Online',teacher:'Mr Tunde Bello',day:'Tue',hour:18,room:'Online',n:4,cap:8,att:87,mode:'online'},{id:'k10',name:'Voice ensemble · Hybrid',teacher:'Ms Ruth Alabi',day:'Sun',hour:15,room:'Hall + online',n:16,cap:24,att:92,mode:'hybrid'});
const classForM=(inst,mode)=>classFor(inst).concat(D.classes.filter(c=>c.mode!=='onsite'&&c.name.toLowerCase().startsWith(inst.toLowerCase().slice(0,4)))).filter((c,i,a)=>a.indexOf(c)===i).filter(c=>mode==='Online'?c.mode!=='onsite':c.mode!=='online');
const TZ={Online:{city:'London',off:-1}}; /* the family's offset from Lagos, hours */
const localTime=(a,c)=>{const z=a.tz||{city:'Lagos',off:0};const h=(c.hour+z.off+24)%24;return String(h).padStart(2,'0')+':00 '+z.city};
/* the legacy joiners become applications; each person is one thread */
const tmpl=o=>Object.assign({other:'',inst:['Piano'],level:'Grade 1',prog:'Saturday academy',centre:'Lagos main',school:'Not given',cls:'',address:'',lga:'',state:'Lagos',p2:null,filledBy:'parent',heard:'',promo:'',agree:{participation:1,medical:1,data:1,comms:1,media:1},medical:'None',bursary:null,photo:true,known:null,earlier:0,why:'',status:'accepted',kind:'student',mode:'In person',cur:'NGN',fee:'paid',dup:0,outcome:'offer',letter:null,thread:[],events:[]},o);
const legacy=[
 tmpl({id:'a9',first:'Zara',last:'Ahmed',dob:'2013-07-01',inst:['Piano'],level:'Grade 3',p1:['Fatima Ahmed','Mother','08075556677','fatima.ahmed@mail.ng'],applied:D.d(-24),stage:'enrolled',agreement:'signed',deposit:{amt:45000,paid:true},course:'Piano · Grade 3',cohort:{t:'Piano 3 · Sat',f:9,c:10,id:'k2'},start:'2026-12-12',ref:'ADM-26-0391',gs:{orient:true,docs:false,card:false,helper:'Aisha Musa'}}),
 tmpl({id:'a10',first:'Kelechi',last:'Uba',dob:'2017-02-09',inst:['Drums'],level:'Grade 1',p1:['Ada Uba','Mother','08038889900','ada.uba@mail.ng'],applied:D.d(-26),stage:'enrolled',agreement:'signed',deposit:{amt:45000,paid:true},course:'Drums · Grade 1',cohort:{t:'Drums 1 · Sat',f:6,c:8,id:'k5'},start:'2026-12-12',ref:'ADM-26-0388',bursary:{pct:50,why:'Mother is a widow with three children.',status:'awarded',award:50},gs:{orient:false,docs:false,card:false,helper:''}}),
 tmpl({id:'a11',first:'Tunde',last:'Afolabi',dob:'2015-10-19',inst:['Guitar'],level:'Beginner',p1:['Bose Afolabi','Mother','08099990011','bose.afolabi@mail.ng'],applied:D.d(-14),stage:'offer_accepted',agreement:'family',deposit:{amt:45000,paid:false},course:'Guitar · Beginner',cohort:{t:'Guitar 2 · Sat',f:12,c:12,id:'k4'},start:'2027-01-18',ref:'ADM-26-0402'}),
 tmpl({id:'a12',first:'Chinedu',last:'Okeke',dob:'2014-03-03',inst:['Violin'],level:'Grade 2',p1:['Ifeoma Okeke','Mother','08066660012','ifeoma.okeke@mail.ng'],applied:D.d(-13),stage:'offer_accepted',agreement:'awaiting',deposit:{amt:45000,paid:true},course:'Violin · Grade 2',cohort:{t:'Violin 2 · Sat',f:11,c:12,id:'k3'},start:'2026-12-12',ref:'ADM-26-0405'}),
 tmpl({id:'a13',first:'Adaeze',last:'Nnamdi',dob:'2014-09-12',inst:['Piano'],level:'Grade 2',prog:'Saturday academy',centre:'Online',mode:'Online',cur:'USD',tz:{city:'London',off:-1},p1:['Chiamaka Nnamdi','Mother','+447700900123','c.nnamdi@mail.co.uk'],applied:D.d(-21),stage:'enrolled',agreement:'signed',deposit:{amt:60,paid:true,cur:'USD'},course:'Piano · Grade 2',cohort:{t:'Piano 2 · Online · Sat',f:5,c:8,id:'k8'},start:'2026-12-12',ref:'ADM-26-0394',gs:{orient:false,docs:true,card:false,helper:'Aisha Musa'}}),
];
legacy.forEach(a=>{if(a.school==='Not given')a.school=({Zara:'Corona School',Kelechi:'Lekki British School',Tunde:'Dowen College',Chinedu:'King’s College',Adaeze:'Harris Academy, London'})[a.first]||'Not given';a.cls=a.cls||({Zara:'Year 8',Kelechi:'Year 4',Tunde:'Year 6',Chinedu:'JSS 3',Adaeze:'Year 8'})[a.first]||'';a.name=a.first+' '+a.last;a.age=Math.floor((NOW-new Date(a.dob))/31557600000);a.stageAt=D.d(-6);a.letter={ref:'MAM/OFF/26/0'+(140+R.A.length),issued:new Date(+a.applied+5*864e5),viewed:2,answered:'Accepted'};a.events=[{t:'Application received',at:a.applied,by:'Online form'},{t:'Offer made · '+a.cohort.t,at:a.letter.issued,by:'Aisha Musa'},{t:'Offer accepted',at:new Date(+a.applied+7*864e5),by:a.p1[0]}].concat(a.stage==='enrolled'?[{t:'Enrolled',at:new Date(+a.applied+12*864e5),by:'Aisha Musa'}]:[]);a.thread=[{who:a.p1[0],at:a.applied,body:'Application for '+a.first+'.'}];R.A.push(a)});
const T=R.A.find(a=>a.id==='a2');if(T)T.tz={city:'London',off:-1};
/* the enrolled ones point at their student records; Adaeze is a new online student */
if(!D.fams.find(f=>f.sur==='Nnamdi'))D.fams.push({id:'f10',name:'Nnamdi family',sur:'Nnamdi',guardian:'Chiamaka Nnamdi',phone:'+447700900123',kids:['Adaeze'],owed:0,centre:'Online'});
if(!STU.find(s=>s.name==='Adaeze Nnamdi'))STU.push({id:'sf100',name:'Adaeze Nnamdi',first:'Adaeze',fam:'f10',classes:['k8'],att:100,owed:0,status:'registering',no:'MAM-0378',dob:'2014-09-12',rating:'on_track',prog:'Saturday academy',joined:'2026-12-01',inst:['Piano'],grade:'Grade 2',teacher:'Mrs Adaeze Nnaji',school:'Harris Academy, London',medical:'None',collect:['Chiamaka Nnamdi'],consent:{photos:true,web:false,perform:true},card:null,portal:true,notes:'',scope:'full',mastery:[['Technique',0],['Reading',0],['Theory',0],['Performance',0]],online:true,tz:{city:'London',off:-1}});
R.A.forEach(a=>{if(a.stage!=='enrolled')return;const s=STU.find(x=>x.name===a.name);if(s){a.student=s.id;s.app=a.id;if(a.gs){s.gs=a.gs;s.status=['orient','docs','card'].every(k=>a.gs[k])?'active':'registering'}if(a.mode==='Online'){s.online=true;s.tz=a.tz}}});

/* ── 1 · Confirm the place (application) ── */
const AGR={none:'Not sent',family:'With the family to sign',paper:'Signed online · paper copy to receive',awaiting:'Paper copy received · to countersign',signed:'Signed by everyone'};
const money=(a,amt)=>a.cur==='USD'?'$'+amt:naira(amt);
function confirmSteps(a){const dep=a.deposit&&a.deposit.paid,ag=a.agreement||'none',enr=a.stage==='enrolled';
 return [
  {k:'deposit',l:'Deposit paid',ok:!!dep,s:dep?money(a,a.deposit.amt)+' paid':money(a,a.deposit?a.deposit.amt:45000)+' due · '+(a.mode==='Online'?'paid online by card':'online or at the office'),go:dep?null:'Check the deposit'},
  {k:'agreement',l:'Membership agreement',ok:ag==='signed',s:AGR[ag]+(a.mode==='Online'&&ag==='family'?' · online families sign online only':''),go:{none:'Send the agreement',family:'Resend the link',paper:'Receive the signed copy',awaiting:'Countersign'}[ag]||null},
  {k:'enrol',l:'Enrol',ok:enr,s:enr?'Enrolled':dep&&ag==='signed'?'Ready: makes the record, class and teacher':'Opens when the deposit is paid and the agreement signed',go:enr?null:(dep&&ag==='signed'?'Enrol now':null)}]}
const confirming=a=>a.stage==='offer_accepted';
const stageLabelJ=stageLabel;stageLabel=a=>confirming(a)?'Confirming · '+confirmSteps(a).filter(x=>x.ok).length+' of 3':stageLabelJ(a);
const stageToneJ=stageTone;stageTone=a=>confirming(a)?'wait':stageToneJ(a);
COLL.applications.tabs.splice(5,0,['confirming','Confirming','clipboard-check',r=>confirming(r)]);
COLL.applications.tabs=COLL.applications.tabs.map(t=>t[0]==='decided'?['decided','Offers out','send',r=>r.outcome==='offer'&&r.stage==='decision_made']:t);
COLL.applications.tabs.splice(COLL.applications.tabs.findIndex(t=>t[0]==='closed'),0,['enrolled','Enrolled','user-check',r=>r.stage==='enrolled']);
COLL.applications.tabs[0]=['open','To decide','inbox',r=>['submitted','under_review','assessment'].includes(r.stage)||(r.outcome==='waitlist'&&r.stage==='decision_made')];
Object.assign(ACT,{
 'Send the agreement':a=>{a.agreement='family';logEv(a,'Agreement sent');render();toast('Agreement sent to '+a.p1[3])},
 'Resend the link':a=>toast('Agreement link resent to '+a.p1[3]),
 'Copy the link for WhatsApp':a=>toast('Link copied — paste it into WhatsApp'),
 'Receive the signed copy':a=>Modal.open({title:'Receive the signed copy',sub:a.name+' · membership agreement',intro:'Check the family signed in ink with a witness, then photograph the signed page.',fields:[{id:'w',l:'Witnessed',type:'select',req:1,opts:[['','Choose…'],['home','Yes — witnessed at home'],['here','No — I’ll witness when I countersign']]},{id:'photo',l:'Photo of the signed page',type:'select',req:1,opts:[['','Choose…'],['yes','Taken and attached']]}],submit:'Received',onSave:()=>move(a,x=>{x.agreement='awaiting';logEv(x,'Paper copy received')},'Paper copy received · '+a.name)}),
 Countersign:a=>Modal.open({title:'Countersign for MAM Academy',sub:a.name+' · membership agreement',fields:[{id:'role',l:'Your role',req:1,v:'Head of operations'},{id:'sig',l:'Type your full name to sign',req:1,v:'',check:v=>v.trim().toLowerCase()===ME.name.toLowerCase()?'':'Type your name exactly: '+ME.name}],submit:'Countersign',onSave:()=>move(a,x=>{x.agreement='signed';logEv(x,'Agreement countersigned')},'Agreement signed by everyone · '+a.name)}),
});
/* Check the deposit no longer jumps ahead; Enrol waits for both; enrolling hands over to the student */
ACT['Check the deposit']=a=>Modal.open({title:'Check the deposit',sub:money(a,a.deposit.amt)+' from '+a.p1[0],intro:a.mode==='Online'?'Online families pay by card; the payment shows here once it settles.':'A payment recorded at the office needs a second person to check it before it counts.',fields:[{id:'ref',l:'Payment reference',req:1,v:''},{id:'how',l:'How it was paid',type:'select',req:1,opts:[['','Choose…'],'Bank transfer','Card online','Cash at the office']}],submit:'Mark as paid',
 onSave:v=>move(a,x=>{x.deposit.paid=true;x.stage='offer_accepted';if(x.letter)x.letter.answered='Accepted';x.agreement=x.agreement||'family';logEv(x,'Deposit paid · '+v.ref)},'Deposit paid · '+a.name)});
ACT['Enrol now']=a=>{const st=confirmSteps(a);if(!st[0].ok)return toast('The deposit isn’t paid yet.');if(!st[1].ok)return toast('The agreement isn’t signed by everyone yet.');
 const s=enrol(a);s.status='registering';s.gs={orient:false,docs:false,card:false,helper:''};if(a.mode==='Online'){s.online=true;s.tz=a.tz}a.stage='enrolled';a.stageAt=new Date(NOW);logEv(a,'Enrolled · '+s.no+' · getting started');render();
 toast('Enrolled · '+s.no+' · getting started is on '+a.first+'’s record')};
/* the application panel: Ready → Confirm the place */
const appPanelJ=COLL.applications.panel;COLL.applications.panel=r=>{const p=appPanelJ(r);
 if(r.stage==='offer_accepted'||r.stage==='enrolled'){const st=confirmSteps(r),done=st.filter(x=>x.ok).length,next=st.find(x=>!x.ok&&x.go);
  p.tabs=p.tabs.map(t=>t[0]==='ready'?['confirm','Confirm '+done+'/3']:t).filter(t=>t[0]!=='consent');
  const b0=p.body;p.body=t=>t==='confirm'||t==='ready'?[{h:r.stage==='enrolled'?'Place confirmed':'Confirm the place · '+done+' of 3',sub:r.stage==='enrolled'?'Enrolled. Getting started (orientation, documents, ID card) is on the student’s record.':'The place is confirmed when the deposit is paid and the agreement is signed',list:st.map(x=>({i:x.ok?'circle-check':'circle-dashed',t:x.l,s:x.s,tone:x===next?'next':'',go:x.go}))}]
   .concat(r.student?[{h:'Student record',list:[{i:'user-round',t:(STU.find(s=>s.id===r.student)||{}).no,s:(STU.find(s=>s.id===r.student)||{}).status==='registering'?'Getting started':'Current student',go:'Open their record'}]}]:[]):b0(t);
  if(r.stage==='offer_accepted')p.actions=next?[[next.go,{'Check the deposit':'banknote','Enrol now':'user-plus','Receive the signed copy':'file-check',Countersign:'pen-line','Resend the link':'send','Send the agreement':'send'}[next.go]||'check',1],['Resend the letter','send']]:[['Resend the letter','send',1]];
  if(p.stepper)p.stepper.steps=p.stepper.steps.map(s=>s.l==='Offer accepted'&&confirming(r)?Object.assign({},s,{l:'Confirming '+done+'/3'}):s)}
 if(r.mode==='Online')p.pills=p.pills.map(x=>/Online · fees/.test(x)?'<span class="pill"><i data-lucide="globe"></i>Online · '+(r.tz?r.tz.city+' · ':'')+'fees in '+r.cur+'</span>':x);
 return p};
const appBriefJ=COLL.applications.brief;COLL.applications.brief=r=>{const b=appBriefJ(r);
 if(r.stage==='offer_accepted'){const st=confirmSteps(r);b.stats[0]=['Confirming',st.filter(x=>x.ok).length+' of 3',''];b.stats[2]=['Starts',r.start?new Date(r.start).toLocaleDateString('en-GB',{day:'numeric',month:'short'}):'Not set',''];
  b.sections=[{h:'Confirm the place',list:st.map(x=>({i:x.ok?'circle-check':'circle-dashed',t:x.l,s:x.ok?'':x.s,go:x.go}))}].concat(b.sections.filter(s=>s.h!=='Still to do'))}
 if(r.stage==='enrolled'&&r.student){b.sections.unshift({h:'Enrolled',list:[{i:'user-round',t:(STU.find(s=>s.id===r.student)||{}).no,s:'Getting started is on the student’s record',go:'Open their record'}]})}
 if(r.mode==='Online'&&r.tz)b.sections.forEach(s=>{if(s.h==='Applicant')s.rows.push(['Joins from',r.tz.city+' · '+Math.abs(r.tz.off)+' h '+(r.tz.off<0?'behind':'ahead of')+' Lagos'])});
 b.actions=COLL.applications.panel(r).actions;return b};
/* offers: online applicants see online/hybrid classes with their local time */
const offer0=ACT['Make an offer'];ACT['Make an offer']=a=>{if(a.mode!=='Online')return offer0(a);const ks=classForM(a.inst[0],'Online');
 Modal.open({title:'Offer '+a.first+' an online place',sub:'Classes run on Lagos time · '+(a.tz?a.tz.city+' is '+Math.abs(a.tz.off)+' h '+(a.tz.off<0?'behind':'ahead'):''),fields:[{id:'cls',l:'Online or hybrid class',type:'select',req:1,opts:[['','Choose…']].concat(ks.map(c=>[c.id,c.name+' · '+c.day+' '+String(c.hour).padStart(2,'0')+':00 Lagos = '+localTime(a,c)+' · '+(c.cap-c.n)+' left']))},{id:'level',l:'Level',type:'select',req:1,v:(a.course||'').split(' · ')[1]||'',opts:[['','Choose…'],'Beginner','Grade 1','Grade 2','Grade 3','Grade 4','Grade 5']},{id:'start',l:'Start date',type:'date',req:1,half:1,v:'2027-01-18'},{id:'dep',l:'Deposit ('+a.cur+')',type:'text',req:1,half:1,v:'60',help:'Tuition carries the online surcharge; the deposit doesn’t.'},{id:'lapse',l:'Offer lapses',type:'date',req:1,half:1,v:'2026-12-19'}],submit:'Make the offer',
  onSave:v=>move(a,x=>{const k=clsById(v.cls);x.course=x.inst[0]+' · '+v.level;x.cohort={t:k.name+' · '+k.day,f:k.n,c:k.cap,id:k.id};x.stage='decision_made';x.outcome='offer';x.start=v.start;x.offeredAt=new Date(NOW);x.deposit={amt:+v.dep,paid:false};x.letter={ref:'MAM/OFF/26/0'+(200+R.A.indexOf(x)),issued:new Date(NOW),viewed:0,answered:null};logEv(x,'Online offer · '+k.name)},'Online offer made · '+a.name)})};

/* ── 2 · Getting started (student) ── */
function startSteps(s){const g=s.gs||{},on=!!s.online;return [
 {k:'orient',l:on?'Tech-check call':'Orientation',ok:!!g.orient,s:g.orient?'Done':on?'15 minutes on the class link: camera, microphone, connection'+(Math.floor((NOW-new Date(s.dob))/31557600000)<18?' · a parent in the room':''):'A short visit with a parent before the first class',go:g.orient?null:(on?'Book the tech check':'Mark orientation done')},
 {k:'docs',l:'Documents',ok:!!g.docs,s:g.docs?(on?'Uploaded online':'Received'):on?'Birth certificate and a photo, uploaded in the family app':'Birth certificate and a photo',go:g.docs?null:'Documents received'},
 {k:'card',l:on?'Digital ID card':'ID card',ok:!!g.card,s:g.card?(on?'In the student app':'Printed'):on?'Sent to the student app once the photo is in':'Printed once the photo is in',go:g.card||!g.docs?null:(on?'Send the digital card':'Print the ID card')}]}
const startDone=s=>startSteps(s).filter(x=>x.ok).length;
const SACT={
 'Mark orientation done':s=>{s.gs.orient=true;finish(s,'Orientation done')},
 'Book the tech check':s=>Modal.open({title:'Book '+s.first+'’s tech check',sub:'On the class link · '+(s.tz?s.tz.city+' time shown':''),fields:[{id:'when',l:'When',type:'select',req:1,opts:[['','Choose…'],['a','Wed '+D.fd(D.d(4))+' · 17:00 Lagos = '+(s.tz?(17+s.tz.off)+':00 '+s.tz.city:'')],['b','Thu '+D.fd(D.d(5))+' · 18:00 Lagos = '+(s.tz?(18+s.tz.off)+':00 '+s.tz.city:'')]]},{id:'done',l:'Already done?',type:'select',req:1,opts:[['no','No — book it'],['yes','Yes — it went well']]}],submit:'Save',onSave:v=>{if(v.done==='yes'){s.gs.orient=true;finish(s,'Tech check done')}else{render();toast('Tech check booked · the link is in the family app')}}}),
 'Documents received':s=>{s.gs.docs=true;finish(s,'Documents received')},
 'Print the ID card':s=>{s.gs.card=true;s.card=s.no;finish(s,'ID card printed')},
 'Send the digital card':s=>{s.gs.card=true;s.card=s.no+' · digital';finish(s,'Digital card sent')},
 'Assign a helper':s=>Modal.open({title:'Who’s helping the '+famById(s.fam).name+'?',sub:'Reminded weekly while steps are open',fields:[{id:'h',l:'Helper',type:'select',req:1,v:s.gs.helper||'',opts:[['','Choose…']].concat(D.staff.filter(x=>x.kind==='Admin').map(x=>[x.name,x.name+' · '+x.role]))}],submit:'Assign',onSave:v=>{s.gs.helper=v.h;render();toast(v.h+' is helping the '+famById(s.fam).name)}}),
};
function finish(s,what){const a=R.A.find(x=>x.id===s.app);if(a)logEv(a,what);if(startDone(s)===3){s.status='active';if(a)logEv(a,'Joined · current student')}render();toast(startDone(s)===3?s.first+' is a current student':what+' · '+s.name)}
STU.forEach(s=>{if(s.status==='registering'&&!s.gs)s.gs={orient:true,docs:false,card:false,helper:''}});
const memBriefJ=COLL.members.brief;COLL.members.brief=r=>{const b=memBriefJ(r),a=R.A.find(x=>x.id===r.app);
 if(r.status==='registering'&&r.gs){b.sections.unshift({h:'Getting started · '+startDone(r)+' of 3',sub:r.gs.helper?'Helping: '+r.gs.helper:'Nobody is helping yet',list:startSteps(r).map(x=>({i:x.ok?'circle-check':'circle-dashed',t:x.l,s:x.ok?'':x.s,go:x.go}))});b.alert=null;b.more='';b.actions=[[startSteps(r).find(x=>!x.ok&&x.go)?startSteps(r).find(x=>!x.ok&&x.go).go:'Assign a helper','check',1],['Assign a helper','user-round-plus'],['Message the family','message-circle']]}
 if(r.online){b.pills.push('<span class="pill"><i data-lucide="globe"></i>Online'+(r.tz?' · '+r.tz.city:'')+'</span>');const k=clsById(r.classes[0]);b.sections.forEach(s=>{if(s.h==='Details')s.rows=s.rows.map(x=>x[0]==='Next class'?['Next class',k.day+' '+String(k.hour).padStart(2,'0')+':00 Lagos · '+localTime({tz:r.tz},k)+' · link in the app']:x);if(s.h==='Who can collect'){s.h='Who’s with them on calls';s.rows=[[famById(r.fam).guardian,'Parent · in the room for under-18 calls']]}})}
 if(a)b.sections.push({h:'Application',list:[{i:'file-text',t:a.ref,s:'Applied '+D.fd(a.applied)+' · '+(a.course||a.inst.join(', ')),go:'Open application'}]});return b};
const memPanelJ=COLL.members.panel;COLL.members.panel=r=>{const p=memPanelJ(r),a=R.A.find(x=>x.id===r.app);
 if(r.status==='registering'&&r.gs){p.tabs.unshift(['start','Getting started '+startDone(r)+'/3']);p.notes=p.notes.filter(n=>!/Still joining/.test(n[1]))}
 if(r.online)p.pills.push('<span class="pill"><i data-lucide="globe"></i>Online'+(r.tz?' · '+r.tz.city:'')+'</span>');
 const b0=p.body;p.body=t=>t==='start'?[{h:startDone(r)+' of 3 done',sub:(r.online?'Online: nothing to collect, everything on the class link and in the app':'Before the first class')+' · '+(r.gs.helper?'helping: '+r.gs.helper:'nobody helping yet'),list:startSteps(r).map(x=>({i:x.ok?'circle-check':'circle-dashed',t:x.l,s:x.s,go:x.go}))}].concat(a?[{h:'Application',list:[{i:'file-text',t:a.ref,s:'Place confirmed · '+(a.course||''),go:'Open application'}]}]:[])
  :t==='history'&&a?[{h:'History',sub:'From the application to today',list:a.events.slice().reverse().map(e=>({i:'circle-dot',t:e.t,s:D.fd(e.at)+' · '+e.by})).concat(b0(t)[0].list)}]
  :t==='overview'&&r.online?b0(t).map(g=>g.h==='Safety'?Object.assign({},g,{list:g.list.filter(x=>x.s!=='Can collect'&&!/collect/.test(x.t)).concat([{i:'video',t:'A parent in the room for calls',s:'Safeguarding rule for under-18s online'},{i:'clock',t:'Joins from '+(r.tz?r.tz.city:''),s:'Class times shown in their time in the app'}])}):g):b0(t);
 return p};
window.addEventListener('click',e=>{const b=e.target.closest('.g2-go,[data-cact]');if(!b||curColl()!=='members')return;const s=STU.find(x=>x.id===cs('members').sel);if(!s)return;const label=b.dataset.cact||b.textContent.trim();
 if(label==='Open application'&&s.app){e.preventDefault();e.stopImmediatePropagation();location.hash='admissions/'+s.app;return}
 if(SACT[label]&&s.gs){e.preventDefault();e.stopImmediatePropagation();SACT[label](s)}},true);
COLL.members.tabs=COLL.members.tabs.map(t=>t[0]==='registering'?['registering','Getting started','clipboard-list',r=>r.status==='registering']:t);

/* ── 3 · Agreements across everyone ── */
const agrOf=s=>{const a=R.A.find(x=>x.id===s.app);if(a&&a.agreement)return a.agreement==='signed'?'Signed':'With the family';return s.agr||'Signed'};
STU.forEach((s,k)=>{if(!s.app)s.agr=k%6===2?'Missing':k%6===4?'Needs renewing':'Signed'});
COLL.members.chips.push(['agr','Agreement',r=>agrOf(r)]);
COLL.members.cols.splice(2,0,['Agreement',r=>{const v=agrOf(r);return v==='Signed'?'<span class="age muted">Signed</span>':dot(v==='Missing'?'bad':'wait',v)},'opt']);
COLL.members.actions='<button class="lk" data-sendagr><i data-lucide="file-signature"></i>Send agreements</button><a class="lk" href="#"><i data-lucide="download"></i>Export</a><button class="u-btn sm"><i data-lucide="plus"></i>Add student</button>';
document.addEventListener('click',e=>{if(!e.target.closest('[data-sendagr]'))return;e.preventDefault();e.stopPropagation();const need=STU.filter(s=>['Missing','Needs renewing'].includes(agrOf(s)));
 if(!need.length)return toast('Every student has a signed agreement');
 Modal.open({title:'Send agreements',sub:pl(need.length,'family','families')+' without a current signed agreement',intro:'Each family is emailed a private link to read and sign. Online families sign online only; the rest bring the printed copy too.',fields:[{id:'who',l:'Send to',type:'choices',v:need.map(s=>s.id),opts:need.map(s=>[s.id,s.name+' · '+famById(s.fam).guardian+' · '+agrOf(s).toLowerCase()])},{id:'why',l:'Why now',type:'select',req:1,opts:[['','Choose…'],'Missing from the record','New academic year','The terms changed']}],submit:'Send',
  onSave:v=>{v.who.forEach(id=>{const s=STU.find(x=>x.id===id);s.agr='With the family'});render();toast('Sent to '+pl(v.who.length,'family','families')+' · '+v.why.toLowerCase())}})},true);
/* old addresses */
const renderJ=_render;_render=function(){const [area]=location.hash.slice(1).split('/');if(area==='registration'){cs('members').tab='registering';location.replace('#members');return}if(area==='agreements'){location.replace('#members');return}renderJ()};
COLL.applications.cols=COLL.applications.cols.map(c=>c[0]!=='Ready'?c:['Progress',r=>{if(r.stage==='offer_accepted'){const st=confirmSteps(r);return '<span class="steps">'+st.map(x=>'<i class="'+(x.ok?'on':'')+'"></i>').join('')+'</span><span class="age">'+st.filter(x=>x.ok).length+'/3</span>'}if(r.stage==='enrolled')return '<span class="age muted">Enrolled</span>';return c[1](r)},'opt']);
