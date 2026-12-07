/* ── Admissions, connected. Audit of the prototype against mam-academy (api/modules/admissions, partials/admin-console)
   found these gaps; each is closed here:
   1  Decisions only showed a toast. Now every decision moves the application through the live stages and updates
      everything downstream (readiness, letter, registration, agreement, student record, family).
   2  Auditions was a placeholder. It is now Assessments, with the live rule: placement, not selection. A result places
      a student at a level and never rejects; it sets the placement the offer needs.
   3  Bursaries was a placeholder. Requests come from the applications and from current families; an aid decision
      never changes an admissions decision (live rule), and the award shows on the application.
   4  Letters had no page. The register lists every offer, waiting-list and not-offered letter with its state.
   5  Registration and Agreements were separate lists with their own names. They now come from accepted applications
      and from the students still joining, so one person is one thread from application to first class.
   6  "Enrol" didn't exist. Enrolling makes the student record (number, class, teacher), links or creates the family,
      opens the registration steps and the agreement, and links back to the application.
   7  Placement didn't know the classes. The seat check reads the real class list (filled / capacity), and the offer
      picks a class with seats.
   8  Fix buttons in "Still to do" did nothing. Each runs its move (book an assessment, choose placement, record a
      waiver, check payment, waitlist, close duplicate, ask the family).
   9  Inbox applications didn't open the application. They now link to it.  ── */
ADM_SUBS.splice(0,ADM_SUBS.length,['admissions','Applications'],['auditions','Assessments'],['bursaries','Bursaries'],['letters','Letters'],['registration','Registration'],['agreements','Agreements']);
const classFor=inst=>D.classes.filter(c=>c.name.toLowerCase().startsWith(inst.toLowerCase().slice(0,4))||(inst==='Voice'&&/Voice/.test(c.name)));
const seatWords=c=>c.name+' · '+c.day+' '+String(c.hour).padStart(2,'0')+':00 · '+(c.cap-c.n)+' of '+c.cap+' left';
/* real cohorts on every application */
R.A.forEach(a=>{const k=classFor(a.inst[0])[0];if(k&&a.id!=='a5')a.cohort={t:k.name+' · '+k.day,f:k.n,c:k.cap,id:k.id};a.thread=[{who:a.p1[0],at:a.applied,body:a.why}];a.events=[{t:'Application received',at:a.applied,by:'Online form'}]});
const A5=R.A.find(a=>a.id==='a5');if(A5){const g=clsById('k4');A5.cohort={t:g.name+' · '+g.day,f:g.n,c:g.cap,id:g.id}}
const A7=R.A.find(a=>a.id==='a7');if(A7){A7.agreement='family';A7.deposit={amt:45000,paid:false};A7.course='Violin · Beginner';A7.cohort={t:'Violin 2 · Sat',f:11,c:12,id:'k3'}}
/* placements recorded, letters register, bursary requests from current families */
const PLACED=[{id:'p1',name:'Zara Ahmed',inst:'Piano',level:'Grade 3',at:D.d(-16),by:'Mrs Adaeze Nnaji',note:'Strong reading; work on pedalling.'},{id:'p2',name:'Kelechi Uba',inst:'Drums',level:'Grade 1',at:D.d(-19),by:'Mr Segun Ade',note:'Steady time; start on rudiments book 1.'}];
const LETTERS=()=>R.A.filter(a=>a.letter).map(a=>({id:'l-'+a.id,app:a,ref:a.letter.ref,name:a.name,kind:a.stage==='closed'?'Not offered':a.outcome==='waitlist'?'Waiting list':'Offer',state:a.letter.revoked?'revoked':a.letter.answered?'answered':a.letter.viewed?'viewed':'issued',issued:a.letter.issued,last:a.letter.answered?'Answered: '+a.letter.answered:a.letter.viewed?'Opened '+pl(a.letter.viewed,'time'):'Not opened'}))
 .concat([{id:'l-old1',ref:'MAM/OFF/26/0151',name:'Zara Ahmed',kind:'Offer',state:'answered',issued:D.d(-17),last:'Answered: Accepted'},{id:'l-old2',ref:'MAM/OFF/26/0153',name:'Kelechi Uba',kind:'Offer',state:'answered',issued:D.d(-20),last:'Answered: Accepted'}]);
const BURS_EXTRA=[{id:'b-f3',name:'Okonkwo family',who:'Grace Okonkwo',fam:'f3',pct:30,band:'C',why:'Business closed in August; two terms owed.',status:'pending',raised:D.d(-3)}];
const bursRows=()=>R.A.filter(a=>a.bursary).map(a=>({id:'b-'+a.id,app:a,name:a.last+' family',who:a.p1[0],pct:a.bursary.pct,band:a.bursary.band||(a.bursary.pct>=50?'B':'C'),why:a.bursary.why,status:a.bursary.status||'pending',award:a.bursary.award,raised:a.applied})).concat(BURS_EXTRA);

/* ── moves: one place where an application changes, so everything downstream follows ── */
function logEv(a,t){a.events.push({t,at:new Date(NOW),by:ME.name})}
function snap(a){return JSON.parse(JSON.stringify(a,(k,v)=>k==='app'?undefined:v))}
function restore(a,s){Object.keys(a).forEach(k=>delete a[k]);Object.assign(a,s,{applied:new Date(s.applied),stageAt:new Date(s.stageAt),dob:s.dob});['slot','offeredAt'].forEach(k=>{if(s[k])a[k]=new Date(s[k])});if(a.letter)a.letter.issued=new Date(a.letter.issued);a.thread.forEach(m=>m.at=new Date(m.at));a.events.forEach(m=>m.at=new Date(m.at))}
function move(a,fn,msg){const was=snap(a);fn(a);a.stageAt=new Date(NOW);render();toast(msg,()=>{restore(a,was);render()})}
function enrol(a){
 let fam=D.fams.find(f=>f.sur===a.last);
 if(!fam){fam={id:'f'+(D.fams.length+1),name:a.last+' family',sur:a.last,guardian:a.p1[0],phone:a.p1[2],kids:[],owed:0,centre:a.centre};D.fams.push(fam)}
 fam.kids.push(a.first);
 const no='MAM-'+String(300+STU.length*7).padStart(4,'0'),k=clsById(a.cohort.id)||D.classes[0];k.n++;
 const s={id:'s-'+a.id,name:a.name,first:a.first,fam:fam.id,classes:[k.id],att:100,owed:0,status:'registering',no,dob:a.dob,rating:'on_track',prog:a.prog,joined:(a.start||NOW.toISOString().slice(0,10)),inst:[a.inst[0]],grade:(a.course||'').split(' · ')[1]||a.level,teacher:k.teacher,school:a.school,medical:a.medical,collect:[a.p1[0]],consent:{photos:!!a.agree.media,web:false,perform:!!a.agree.media},card:null,portal:false,notes:'',scope:'full',mastery:[['Technique',0],['Reading',0],['Theory',0],['Performance',0]],app:a.id};
 STU.push(s);a.student=s.id;a.reg=a.reg||{orient:false,docs:false,card:false,helper:''};return s}
const ACT={
 'Start the review':a=>move(a,x=>{x.stage='under_review';logEv(x,'Review started')},'Under review · '+a.name),
 'Book an assessment':a=>Modal.open({title:'Book '+a.first+'’s assessment',sub:'Placement, not selection: the panel places '+a.first+' at a level',fields:[{id:'slot',l:'Slot',type:'select',req:1,opts:[['','Choose a slot…'],[D.d(1,10).toISOString(),'Sat '+D.fd(D.d(1,10))+' · 10:00 · Hall · 2 free'],[D.d(1,12).toISOString(),'Sat '+D.fd(D.d(1,12))+' · 12:00 · Hall · 1 free'],[D.d(8,10).toISOString(),'Sat '+D.fd(D.d(8,10))+' · 10:00 · Hall · 4 free']]},{id:'msg',l:'Message to the family',type:'textarea',v:'Hello '+a.p1[0].split(' ')[0]+', we’d like to hear '+a.first+' play. Please bring any music they’re working on.',req:1}],submit:'Book and tell the family',
  onSave:v=>move(a,x=>{x.stage='assessment';x.slot=new Date(v.slot);x.thread.push({who:'You',mine:true,at:new Date(NOW),body:v.msg});logEv(x,'Assessment booked for '+D.fd(x.slot))},'Assessment booked · '+a.name+' · family told')}),
 'Move the assessment':a=>ACT['Book an assessment'](a),
 'Record the result':a=>{const ks=classFor(a.inst[0]);Modal.open({title:'Record '+a.first+'’s placement',sub:'A result places a student; it never rejects. Re-assessment is open every session.',fields:[{id:'level',l:'Level',type:'select',req:1,v:'',opts:[['','Choose…'],'Beginner','Grade 1','Grade 2','Grade 3','Grade 4','Grade 5']},{id:'cls',l:'Class it points to',type:'select',req:1,opts:[['','Choose…']].concat(ks.map(c=>[c.id,seatWords(c)]))},{id:'work',l:'What to work on (the family reads this)',type:'textarea',req:1,v:''}],submit:'Record placement',
  onSave:v=>move(a,x=>{const k=clsById(v.cls);x.course=x.inst[0]+' · '+v.level;x.cohort={t:k.name+' · '+k.day,f:k.n,c:k.cap,id:k.id};x.stage='under_review';x.placed={level:v.level,work:v.work};PLACED.unshift({id:'p-'+x.id,name:x.name,inst:x.inst[0],level:v.level,at:new Date(NOW),by:ME.name,note:v.work});logEv(x,'Placed at '+v.level)},'Placed at '+v.level+' · '+a.name+' · ready for an offer')})},
 'Make an offer':a=>{const ks=classFor(a.inst[0]);Modal.open({title:'Offer '+a.first+' a place',sub:'The family gets the letter, the agreement to sign and the deposit to pay',fields:[{id:'cls',l:'Class',type:'select',req:1,v:a.cohort&&a.cohort.id||'',opts:[['','Choose…']].concat(ks.map(c=>[c.id,seatWords(c)+(c.n>=c.cap?' · full':'')])),check:x=>{const k=clsById(x);return k&&k.n>=k.cap?'That class is full. Waitlist instead, or pick another.':''}},{id:'level',l:'Level',type:'select',req:1,v:(a.course||'').split(' · ')[1]||'',opts:[['','Choose…'],'Beginner','Grade 1','Grade 2','Grade 3','Grade 4','Grade 5']},{id:'start',l:'Start date',type:'date',req:1,half:1,v:'2027-01-18'},{id:'dep',l:'Acceptance deposit (₦)',type:'text',req:1,half:1,v:'45000',check:x=>/^\d+$/.test(x)?'':'Numbers only.'},{id:'lapse',l:'Offer lapses',type:'date',req:1,half:1,v:'2026-12-19'}],submit:'Make the offer',
  onSave:v=>move(a,x=>{const k=clsById(v.cls);x.course=x.inst[0]+' · '+v.level;x.cohort={t:k.name+' · '+k.day,f:k.n,c:k.cap,id:k.id};x.stage='decision_made';x.outcome='offer';x.start=v.start;x.offeredAt=new Date(NOW);x.deposit={amt:+v.dep,paid:false};x.letter={ref:'MAM/OFF/26/0'+(200+R.A.indexOf(x)),issued:new Date(NOW),viewed:0,answered:null};logEv(x,'Offer made · '+k.name)},'Offer made · '+a.name+' · letter '+'emailed')})},
 'Offer another class':a=>ACT['Make an offer'](a),
 Waitlist:a=>Modal.open({title:'Put '+a.first+' on the waiting list',sub:'The family is emailed; '+a.first+' stays here and can be offered a place later',fields:[{id:'msg',l:'Message to the family',type:'textarea',req:1,v:'Hello '+a.p1[0].split(' ')[0]+', thank you for '+a.first+'’s application. The places in '+(a.cohort?a.cohort.t:'the class')+' are full this intake, so '+a.first+' is on our waiting list. We’ll write as soon as a place opens.'}],submit:'Waitlist and tell the family',
  onSave:v=>move(a,x=>{x.stage='decision_made';x.outcome='waitlist';x.letter={ref:'MAM/WL/26/0'+(90+R.A.indexOf(x)),issued:new Date(NOW),viewed:0,answered:null};x.thread.push({who:'You',mine:true,at:new Date(NOW),body:v.msg});logEv(x,'Waitlisted')},'Waitlisted · '+a.name+' · family told')}),
 Decline:a=>Modal.open({title:'Decline '+a.first+'’s application',sub:'Pick the reason; the family reads its sentence in the letter',fields:[{id:'r',l:'Reason',type:'select',req:1,opts:[['','Choose…']].concat(DECLINE.filter(d=>!(d[0]==='level')).map(d=>[d[0],d[1]])),help:'“Not the right level” isn’t offered: an assessment places, it never rejects.'},{id:'extra',l:'A line of your own (optional)',type:'textarea',v:''}],submit:'Decline and send the letter',danger:null,
  onSave:v=>move(a,x=>{x.stage='closed';x.outcome=null;x.closedReason=v.r;x.letter={ref:'MAM/NO/26/0'+(40+R.A.indexOf(x)),issued:new Date(NOW),viewed:0,answered:null};logEv(x,'Declined · '+DECLINE.find(d=>d[0]===v.r)[1])},'Declined · '+a.name+' · letter sent')}),
 'Ask the family':a=>Modal.open({title:'Ask '+a.p1[0].split(' ')[0]+' for something',sub:'Emailed to '+a.p1[3]+'. The application stays here, marked as in hand.',fields:[{id:'msg',l:'What you need',type:'textarea',req:1,v:!a.photo?'Hello '+a.p1[0].split(' ')[0]+', could you send a clear photo of '+a.first+' for the ID card? A phone photo against a plain wall is perfect.':''}],submit:'Send',
  onSave:v=>{a.thread.push({who:'You',mine:true,at:new Date(NOW),body:v.msg});logEv(a,'Asked the family');render();toast('Sent to '+a.p1[3])}}),
 'Send a reminder':a=>{a.thread.push({who:'You',mine:true,at:new Date(NOW),body:'A reminder: '+a.first+'’s place is held until '+D.fd(D.d(7))+'.'});logEv(a,'Reminder sent');render();toast('Reminder sent · '+a.p1[3])},
 'Resend the letter':a=>{toast('Letter '+a.letter.ref+' resent to '+a.p1[3])},
 'Withdraw the offer':a=>move(a,x=>{x.stage='closed';x.closedReason='withdrawn';x.outcome=null;if(x.letter)x.letter.revoked=true;logEv(x,'Offer withdrawn')},'Offer withdrawn · '+a.name),
 'Close as duplicate':a=>move(a,x=>{x.stage='closed';x.closedReason='duplicate';x.dup=0;logEv(x,'Closed as a duplicate')},'Closed as a duplicate · '+a.name),
 Reopen:a=>move(a,x=>{x.stage='under_review';x.closedReason=null;logEv(x,'Reopened')},'Reopened · '+a.name),
 'Check the deposit':a=>Modal.open({title:'Check the deposit',sub:naira(a.deposit.amt)+' from '+a.p1[0],intro:'A payment recorded at the office needs a second person to check it before it counts.',fields:[{id:'ref',l:'Payment reference',req:1,v:''},{id:'how',l:'How it was paid',type:'select',req:1,opts:[['','Choose…'],'Bank transfer','Card online','Cash at the office']}],submit:'Mark as paid',
  onSave:v=>move(a,x=>{x.deposit.paid=true;x.stage='offer_accepted';if(x.letter)x.letter.answered='Accepted';x.agreement=x.agreement||'family';logEv(x,'Deposit paid · '+v.ref)},'Deposit paid · '+a.name)}),
 'Enrol now':a=>{if(!a.deposit||!a.deposit.paid)return toast('The deposit isn’t paid yet. Check the deposit first.');const s=enrol(a);a.stage='enrolled';a.stageAt=new Date(NOW);logEv(a,'Enrolled · '+s.no);render();toast('Enrolled · '+s.no+' · registration started')},
 'Resend the agreement and fee':a=>toast('Agreement and '+naira(a.deposit?a.deposit.amt:45000)+' deposit link resent to '+a.p1[3]),
 'Open their record':a=>{if(a.student)location.hash='members/'+a.student;else toast('Not enrolled yet')},
 /* readiness fixes */
 'Record waiver':a=>Modal.open({title:'Waive the registration fee',fields:[{id:'why',l:'Reason (kept on the application)',type:'textarea',req:1,v:''}],submit:'Record waiver',onSave:v=>move(a,x=>{x.fee='waived';logEv(x,'Fee waived · '+v.why)},'Registration fee waived')}),
 'Check payment':a=>Modal.open({title:'Check the registration fee',sub:'Recorded at the office by Aisha Musa',fields:[{id:'ok',l:'The payment arrived',type:'select',req:1,opts:[['','Choose…'],['yes','Yes — it’s in the account'],['no','No — not found']]}],submit:'Confirm',onSave:v=>move(a,x=>{x.fee=v.ok==='yes'?'paid':'unpaid';logEv(x,v.ok==='yes'?'Fee checked':'Fee not found')},v.ok==='yes'?'Fee checked · paid':'Marked as not paid')}),
 'Book assessment':a=>ACT['Book an assessment'](a),'Choose placement':a=>ACT['Make an offer'](a),'Put on waiting list':a=>ACT.Waitlist(a),'Close duplicate':a=>ACT['Close as duplicate'](a),'Ask family':a=>ACT['Ask the family'](a),
};
ACT['Accept']=ACT['Make an offer'];
/* current record helpers */
const curApp=()=>{const page=curColl(),s=cs(page||'applications');if(page==='applications')return R.A.find(x=>x.id===s.sel);const row=(COLL[page]&&COLL[page].rows().find(x=>x.id===s.sel));return row&&row.app};
window.addEventListener('click',e=>{const b=e.target.closest('[data-cact],.g2-go');if(!b)return;const page=curColl();if(!['applications','auditions','bursaries','letters','registration','agreements'].includes(page))return;
 const label=b.dataset.cact||b.textContent.trim();
 if(page==='bursaries')return BACT(label,e);if(page==='registration'||page==='agreements')return RACT(page,label,e);
 const a=curApp();if(!a)return;const fn=ACT[label]||(label==='Open application'?()=>{location.hash='admissions/'+a.id}:null);if(!fn)return;e.preventDefault();e.stopImmediatePropagation();fn(a)},true);
/* the ⋯ menu runs the same moves */
const cmore1=MENUS.cmore;MENUS.cmore=b=>{const m=cmore1(b),page=curColl();if(page==='applications'){m.items=m.items.map(x=>Object.assign(x,{sub:undefined}));m.onPick=id=>{const a=curApp();ACT[id]?ACT[id](a):toast(id)}}return m};

/* ── Assessments ── */
COLL.auditions={area:'Admissions',title:'Assessments',search:'Search applicants…',rows:()=>R.A.filter(a=>a.stage==='assessment').map(a=>({id:'as-'+a.id,app:a,name:a.name,inst:a.inst[0],asked:a.level,slot:a.slot,state:'booked'})).concat(PLACED.map(p=>({id:p.id,name:p.name,inst:p.inst,asked:'',level:p.level,slot:p.at,by:p.by,note:p.note,state:'placed'}))),
 actions:'<button class="u-btn sm"><i data-lucide="calendar-plus"></i>Add slots</button>',
 stats:()=>[['Booked',String(R.A.filter(a=>a.stage==='assessment').length),'Waiting for a panel',''],['Placed this term',String(PLACED.length),'Ready for an offer','ok'],['Free slots',String(7),'Next two Saturdays','']],
 tabs:[['booked','Booked','calendar-clock',r=>r.state==='booked'],['placed','Placed','circle-check',r=>r.state==='placed'],['all','All','list',()=>true]],
 chips:[['inst','Instrument',r=>r.inst]],sorts:[['slot','By date',(a,b)=>a.slot-b.slot]],text:r=>r.name+' '+r.inst,
 cols:[['Applicant',r=>avt(r.name,r.app?r.app.ref:'Placed by '+r.by)],['Instrument',r=>'<span class="kind"><i data-lucide="music"></i>'+r.inst+'</span>'+(r.asked?'<small class="sub2">Said: '+esc(r.asked)+'</small>':'')],['When',r=>'<span class="mono">'+D.fd(r.slot)+(r.state==='booked'?' · '+D.ft(r.slot):'')+'</span>'],['Result',r=>r.state==='placed'?dot('ok','Placed at '+r.level):dot('wait','Booked'),'r']],
 panel:r=>({title:r.name,sub:r.inst+(r.app?' · '+r.app.ref:''),pills:[r.state==='placed'?dot('ok','Placed at '+r.level):dot('wait','Booked · '+D.fd(r.slot))],
  notes:[['info','Placement, not selection: a result places a student at a level and says what to work on. It never rejects.']],
  groups:r.state==='placed'?[{h:'Placement',rows:[['Level',r.level],['Placed by',r.by],['What to work on',r.note]]}]:[{h:'Booked',rows:[['When',D.fd(r.slot)+' · '+D.ft(r.slot)+' · Hall'],['Panel','Mrs Adaeze Nnaji, Mr Tunde Bello'],['They said',r.asked]]}],
  actions:r.state==='placed'?[['Open application','file-text',1]]:[['Record the result','clipboard-check',1],['Move the assessment','calendar-clock'],['Open application','file-text']]})};
/* ── Bursaries ── */
COLL.bursaries={area:'Admissions',title:'Bursaries',search:'Search families…',rows:bursRows,
 actions:'<a class="lk" href="#"><i data-lucide="sliders-horizontal"></i>Income bands</a>',
 stats:()=>{const r=bursRows();return [['Awaiting a decision',String(r.filter(x=>x.status==='pending').length),'',''],['Awarded this term',String(r.filter(x=>x.status==='awarded').length),r.filter(x=>x.status==='awarded').map(x=>x.award+'%').join(', ')||'None yet','ok'],['Sibling discount','10%','Applied automatically','']]},
 tabs:[['pending','Awaiting a decision','inbox',r=>r.status==='pending'],['decided','Decided','circle-check',r=>r.status!=='pending'],['all','All','list',()=>true]],
 chips:[['band','Band',r=>'Band '+r.band]],sorts:[['raised','Oldest first',(a,b)=>a.raised-b.raised]],text:r=>r.name+' '+r.who,
 cols:[['Family',r=>avt(r.name,r.who+(r.app?' · applying':' · current family'))],['Band',r=>'Band '+r.band,'opt'],['Asked',r=>'<span class="age">'+r.pct+'%</span>'],['Status',r=>r.status==='pending'?dot('wait','Awaiting a decision'):r.status==='awarded'?dot('ok','Awarded '+r.award+'%'):dot('','Not awarded'),'r']],
 panel:r=>({title:r.name,sub:'Bursary request · Band '+r.band,pills:[r.status==='pending'?dot('wait','Awaiting a decision'):r.status==='awarded'?dot('ok','Awarded '+r.award+'%'):dot('','Not awarded')],
  notes:[['info','An aid decision never changes an admissions decision. '+(r.app?r.app.first+'’s application goes on as it is.':'')]],
  groups:[{h:'Request',rows:[['Asked for',r.pct+'% of fees'],['Why',r.why],['Income band','Band '+r.band]]}],
  actions:r.status==='pending'?[['Award','heart-handshake',1],['Not this time','circle-x']].concat(r.app?[['Open application','file-text']]:[]):[['Change the decision','repeat',1]].concat(r.app?[['Open application','file-text']]:[])})};
function BACT(label,e){const page='bursaries',r=bursRows().find(x=>x.id===cs(page).sel);if(!r)return;e.preventDefault();e.stopImmediatePropagation();
 const set=(st,award)=>{const tgt=r.app?r.app.bursary:BURS_EXTRA.find(x=>x.id===r.id);const was=Object.assign({},tgt);tgt.status=st;tgt.award=award;if(r.app)logEv(r.app,st==='awarded'?'Bursary '+award+'% awarded':'Bursary not awarded');render();toast((st==='awarded'?'Awarded '+award+'%':'Not awarded')+' · '+r.name,()=>{Object.assign(tgt,was);render()})};
 if(label==='Open application'&&r.app){location.hash='admissions/'+r.app.id;return}
 if(label==='Award'||label==='Change the decision')Modal.open({title:'Award a bursary · '+r.name,sub:'Credited to the family’s fees each term',fields:[{id:'pct',l:'Award',type:'select',req:1,v:String(r.pct),opts:[['10','10%'],['25','25%'],['30','30%'],['50','50%'],['75','75%'],['100','100%']]},{id:'terms',l:'For',type:'select',req:1,opts:['This term','This academic year','Until reviewed']},{id:'note',l:'Note to the family',type:'textarea',req:1,v:'We’re glad to support '+(r.app?r.app.first:'your child')+'’s lessons.'}],submit:'Award',onSave:v=>set('awarded',+v.pct)});
 else if(label==='Not this time')Modal.open({title:'Not this time · '+r.name,fields:[{id:'note',l:'Note to the family',type:'textarea',req:1,v:'Every award in this round has been made, and the committee could not make another.'}],submit:'Send',onSave:()=>set('declined',0)});}
/* ── Letters ── */
COLL.letters={area:'Admissions',title:'Letters',search:'Search references, learners…',rows:LETTERS,
 actions:'<a class="lk" href="#"><i data-lucide="pen-line"></i>Signatory</a>',
 tabs:[['all','All','file-text',()=>true],['unanswered','Not answered','clock',r=>r.kind==='Offer'&&r.state!=='answered'&&r.state!=='revoked'],['answered','Answered','circle-check',r=>r.state==='answered'],['revoked','Withdrawn','circle-x',r=>r.state==='revoked']],
 chips:[['kind','Kind',r=>r.kind]],sorts:[['issued','Newest first',(a,b)=>b.issued-a.issued]],text:r=>r.ref+' '+r.name,
 cols:[['Reference',r=>'<b class="mono">'+r.ref+'</b>'],['Learner',r=>avt(r.name)],['Kind',r=>r.kind,'opt'],['State',r=>dot(...({issued:['new','Issued'],viewed:['wait','Opened'],answered:['ok','Answered'],revoked:['bad','Withdrawn']})[r.state])],['Last',r=>'<span class="age muted">'+esc(r.last)+'</span>','r']],
 panel:r=>({title:r.ref,sub:r.kind+' letter · '+r.name,pills:[dot(...({issued:['new','Issued'],viewed:['wait','Opened'],answered:['ok','Answered'],revoked:['bad','Withdrawn']})[r.state])],
  groups:[{h:'Letter',rows:[['Issued',D.fd(r.issued)],['Signed by','Funmi Adeyemi · Head of operations'],['Last',r.last]]}],
  actions:[['Open the letter','file-text',1],['Resend','send']].concat(r.app?[['Open application','file-text']]:[])})};
window.addEventListener('click',e=>{if(curColl()!=='letters')return;const b=e.target.closest('[data-cact]');if(!b)return;const r=LETTERS().find(x=>x.id===cs('letters').sel);if(!r)return;e.preventDefault();e.stopImmediatePropagation();
 if(b.dataset.cact==='Open application'&&r.app)location.hash='admissions/'+r.app.id;else toast(b.dataset.cact+' · '+r.ref)},true);
/* ── Registration and Agreements come from the applications and the students still joining ── */
const regFromApp=a=>{const g=a.reg||{};const done=[true,!!(a.deposit&&a.deposit.paid),a.agreement==='signed',!!g.orient,!!g.docs,!!g.card];return {id:'r-'+a.id,app:a,name:a.name,guardian:a.p1[0],done:done.filter(Boolean).length,steps:done,helper:g.helper||'',start:a.start||''}};
const REG_LEGACY=REG.filter(r=>r.name!=='Samuel Obi');
COLL.registration.rows=()=>R.A.filter(a=>['offer_accepted','enrolled'].includes(a.stage)).map(regFromApp).concat(REG_LEGACY.map(r=>Object.assign(r,{steps:REG_STEPS.map((s,i)=>i<r.done)})));
const regPanel0=COLL.registration.panel;
COLL.registration.panel=r=>{const p=regPanel0(r);p.groups=[{h:'Steps',sub:'A student starts classes the day the last step is done',list:REG_STEPS.map((s,i)=>({i:r.steps[i]?'circle-check':'circle-dashed',t:s[1],s:r.steps[i]?'Done':'Not yet',tone:!r.steps[i]&&r.steps.slice(0,i).every(Boolean)?'next':''}))}];if(r.app)p.actions=p.actions.concat([['Open application','file-text']]);if(r.app&&r.app.student)p.actions.push(['Open student record','user-round']);return p};
const MOU_LEGACY=MOU.filter(m=>!['Samuel Obi','Grace Etim'].includes(m.name));
COLL.agreements.rows=()=>R.A.filter(a=>a.agreement).map(a=>({id:'m-'+a.id,app:a,name:a.name,guardian:a.p1[0],st:a.agreement,sent:(a.letter?a.letter.issued:a.applied).toISOString().slice(0,10),fam:a.agreement==='family'||a.agreement==='none'?'':NOW.toISOString().slice(0,10)})).concat(MOU_LEGACY);
const agrPanel0=COLL.agreements.panel;COLL.agreements.panel=r=>{const p=agrPanel0(r);if(r.app)p.actions=p.actions.concat([['Open application','file-text']]);return p};
function RACT(page,label,e){const row=COLL[page].rows().find(x=>x.id===cs(page).sel);if(!row)return;const a=row.app;e.preventDefault();e.stopImmediatePropagation();
 if(label==='Open application'&&a){location.hash='admissions/'+a.id;return}
 if(label==='Open student record'&&a&&a.student){location.hash='members/'+a.student;return}
 if(page==='agreements'&&a){const next=label==='Receive the signed copy'?'awaiting':label==='Countersign'?'signed':a.agreement;
  if(['Receive the signed copy','Countersign','Resend the link'].includes(label)&&next){const was=a.agreement;a.agreement=next;if(label!=='Resend the link')logEv(a,label);render();return toast(label==='Resend the link'?'Link resent to '+a.p1[3]:label+' · '+a.name,label==='Resend the link'?null:()=>{a.agreement=was;render()})}}
 if(page==='registration'&&a){a.reg=a.reg||{};if(label==='Tick the next step'){const k=['orient','docs','card'].find(k=>!a.reg[k]);if(!(a.deposit&&a.deposit.paid))return toast('The joining fee comes first. Check the deposit on the application.');if(a.agreement!=='signed')return toast('The agreement isn’t signed yet. See Agreements.');if(!k)return toast('All steps done');a.reg[k]=true;logEv(a,'Registration: '+k);if(!['orient','docs','card'].some(k=>!a.reg[k])&&a.student){const s=STU.find(x=>x.id===a.student);if(s)s.status='active'}render();return toast('Step done · '+a.name)}
  if(/helper|helping/.test(label))return Modal.open({title:'Who’s helping '+a.p1[0].split(' ')[0]+'?',sub:'They’re reminded weekly while steps are open',fields:[{id:'h',l:'Helper',type:'select',req:1,opts:[['','Choose…']].concat(D.staff.filter(s=>s.kind==='Admin').map(s=>[s.name,s.name+' · '+s.role]))}],submit:'Assign',onSave:v=>{a.reg.helper=v.h;render();toast(v.h+' is helping the '+a.last+' family')}})}
 toast(label+' · '+row.name)}
/* the application's own record shows where it went next */
const appPanelL=COLL.applications.panel;COLL.applications.panel=r=>{const p=appPanelL(r);const b0=p.body;
 p.tabs=p.tabs.concat([['history','History']]);
 p.body=t=>t==='history'?[{h:'History',sub:'Everything that happened to this application',list:r.events.slice().reverse().map(e=>({i:'circle-dot',t:e.t,s:D.fd(e.at)+' · '+e.by}))}]
  :t==='app'?b0(t).concat(r.student||r.agreement||r.bursary?[{h:'Connected',list:[r.student?{i:'user-round',t:'Student record',s:STU.find(s=>s.id===r.student).no,go:'Open their record'}:null,r.agreement?{i:'file-signature',t:'Membership agreement',s:MOU_ST[r.agreement][1]}:null,r.bursary?{i:'heart-handshake',t:'Bursary request',s:r.bursary.status==='awarded'?'Awarded '+r.bursary.award+'%':r.bursary.status==='declined'?'Not awarded':'Awaiting a decision · '+r.bursary.pct+'%'}:null].filter(Boolean)}]:[]):b0(t);
 if(r.bursary&&r.bursary.status==='awarded')p.pills=p.pills.map(x=>/Bursary/.test(x)?'<span class="pill"><i data-lucide="heart-handshake"></i>Bursary '+r.bursary.award+'% awarded</span>':x);
 if(r.stage==='offer_accepted')p.actions=[['Enrol now','user-plus',1],['Check the deposit','banknote'],['Resend the letter','send']].filter(x=>!(x[0]==='Check the deposit'&&r.deposit&&r.deposit.paid));
 if(r.stage==='decision_made'&&r.outcome==='offer')p.actions=[['Check the deposit','banknote',1],['Send a reminder','bell'],['Resend the letter','send'],['Withdraw the offer','circle-x',0,'d']];
 if(r.stage==='enrolled')p.actions=[['Open their record','user-round',1]];
 if(r.stage==='assessment')p.actions=p.actions.filter(x=>x[0]!=='Decline');
 return p};
STEPS.student.forEach(()=>{});
const stageLabel0=stageLabel;
/* the applications page: a funnel strip like live's funnel */
COLL.applications.stats=()=>{const A=R.A,open=A.filter(a=>['submitted','under_review','assessment'].includes(a.stage)).length,late=A.filter(overdue).length,offers=A.filter(a=>a.outcome==='offer'&&a.stage==='decision_made').length,acc=A.filter(a=>['offer_accepted','enrolled'].includes(a.stage)).length;
 return [['To decide',String(open),late?late+' past the promise':'All on time',late?'bad':''],['Offers out',String(offers),'Waiting on families',''],['Accepted',String(acc),A.filter(a=>a.stage==='enrolled').length+' enrolled','ok']]};
/* inbox applications open the application */
const inbox0=inbox;inbox=function(){inbox0();const i=items.find(x=>x.id===S.sel);if(!i||i.cat!=='applications'||!i.appId)return;const a=R.A.find(x=>x.id===i.appId);if(!a)return;const q=document.querySelector('.panel .pn-q')||document.querySelector('.panel .pn-pills');if(q&&!document.querySelector('[data-goapp]'))q.insertAdjacentHTML('afterend','<button class="bf-open" data-goapp="'+a.id+'">'+ic('file-text')+'<span>Open the application · '+esc(a.ref)+'</span>'+ic('arrow-right')+'</button>');if(window.lucide)lucide.createIcons({attrs:{class:'ac-ico'}})};
document.addEventListener('click',e=>{const b=e.target.closest('[data-goapp]');if(b){e.preventDefault();e.stopPropagation();S.sel=null;location.hash='admissions/'+b.dataset.goapp}},true);
Object.assign(SUB2COLL,{auditions:'auditions',bursaries:'bursaries',letters:'letters'});
COLL.auditions.brief=null;
/* Musa's sister is a real student, so "already with us" opens her record */
if(!D.fams.find(f=>f.sur==='Bello')){D.fams.push({id:'f9',name:'Bello family',sur:'Bello',guardian:'Hauwa Bello',phone:'08085550007',kids:['Aisha'],owed:0,centre:'Lagos main'});
 STU.push({id:'sf90',name:'Aisha Bello',first:'Aisha',fam:'f9',classes:['k4'],att:93,owed:0,status:'active',no:'MAM-0301',dob:'2013-05-12',rating:'on_track',prog:'Saturday academy',joined:'2024-09-14',inst:['Guitar'],grade:'Grade 2',teacher:'Mr Femi Ojo',school:'Dowen College',medical:'None',collect:['Hauwa Bello','Father: Ibrahim Bello'],consent:{photos:true,web:false,perform:true},card:'MAM-0301',portal:true,notes:'',scope:'full',mastery:[['Technique',78],['Reading',72],['Theory',66],['Performance',81]]})}
ACT['Open record']=a=>{const sur=a.last,s=STU.find(x=>famById(x.fam)&&famById(x.fam).sur===sur&&x.app!==a.id);if(s)location.hash='members/'+s.id;else if(a.known&&a.known.kind==='staff')location.hash='staff';else toast('No record found for '+a.known.name)};
