/* ── Broader records, modelled on NextGenGen's Control Room (applications in cr-tab-inbox, the member record in
   cr-tab-members, registration and agreements in cr-tab-registration), adapted to a music academy:
   - Applications carry everything the form collects (child, school, address, both contacts, programme,
     instrument and level, medical, agreements, bursary, how they heard) plus the desk's warnings (already with us,
     applied before, age outside range, no photo, agreements incomplete) and the full decision set
     (Accept with a start date, Book an audition, Waitlist and Reject with a drafted message, Offer another centre,
     Ask for something, Open the sibling's record).
   - A student is a record with parts: Overview, Attendance, Fees, Requests, Progress, Family, Classes, ID card,
     History. Overview groups: Details, Guardian and school, Standing, Teacher, Safety (medical, who can collect),
     Cards at the gate, Publication consent, Account, In their own words, Staff notes.
   - Registration: the entry steps a new student completes before their first class.
   - Agreements: the membership agreement, signed online by the family, paper copy received, countersigned. ── */
const ADM_SUBS=[['admissions','Applications'],['auditions','Auditions'],['registration','Registration'],['agreements','Agreements'],['bursaries','Bursaries']];
NAV[1][1][0][3].subs=ADM_SUBS;
const mask=p=>p?p.slice(0,4)+' ••• '+p.slice(-3):'';
const R=(()=>{
 const d=D.d;
 const A=[
  {id:'a1',first:'Amara',last:'Okafor',other:'Chiamaka',dob:'2017-03-14',inst:['Piano'],level:'Beginner',prog:'Saturday academy',centre:'Lagos main',status:'new',applied:d(-1),
   school:'Corona School, Ikoyi',cls:'Year 4',address:'14 Bourdillon Rd, Ikoyi',lga:'Eti-Osa',state:'Lagos',p1:['Chioma Okafor','Mother','08031110001','chioma.okafor@mail.ng'],p2:['Emeka Okafor','Father','08031110002'],filledBy:'parent',
   heard:'A friend at church',promo:'',agree:{participation:1,medical:1,data:1,comms:1,media:0},medical:'None',bursary:null,photo:true,known:null,earlier:0,
   why:'Amara has been teaching herself on a keyboard at home for a year and plays everything she hears. We would love Saturday mornings if possible.'},
  {id:'a2',first:'Tobi',last:'Lawal',other:'',dob:'2014-08-02',inst:['Violin'],level:'Grade 3 (ABRSM)',prog:'Saturday academy',centre:'Lagos main',status:'reviewing',applied:d(-2),
   school:'Greensprings School',cls:'JSS 2',address:'3 Admiralty Way, Lekki',lga:'Eti-Osa',state:'Lagos',p1:['Kemi Lawal','Mother','08052220003','kemi.lawal@mail.ng'],p2:null,filledBy:'parent',
   heard:'Instagram',promo:'SPRING10',agree:{participation:1,medical:1,data:1,comms:1,media:1},medical:'Mild asthma; inhaler in his bag',bursary:{pct:50,why:'Single income since March; Tobi has played since he was 7.'},photo:true,known:null,earlier:1,
   why:'Tobi passed Grade 3 with merit last summer with a private teacher who has moved abroad. He wants to keep going towards Grade 5 and play in an orchestra.'},
  {id:'a3',first:'Daniel',last:'Nwosu',other:'Chukwudi',dob:'2019-01-20',inst:['Drums'],level:'Beginner',prog:'Saturday academy',centre:'Lagos main',status:'audition',slot:d(1,10),applied:d(-4),
   school:'Lekki British School',cls:'Year 2',address:'22 Fola Osibo, Lekki Phase 1',lga:'Eti-Osa',state:'Lagos',p1:['Peter Nwosu','Father','08063330004','peter.nwosu@mail.ng'],p2:['Ada Nwosu','Mother','08063330005'],filledBy:'parent',
   heard:'Passed the centre',promo:'',agree:{participation:1,medical:1,data:1,comms:1,media:1},medical:'Peanut allergy (EpiPen)',bursary:null,photo:false,known:null,earlier:0,
   why:'Daniel is 7 and plays in his school band. He is very keen; we would like him to learn properly.'},
  {id:'a4',first:'Ife',last:'Adeyemi',other:'',dob:'2012-05-30',inst:['Voice','Piano'],level:'Choir soloist',prog:'Exam preparation',centre:'Lagos main',status:'audition',slot:d(2,11),applied:d(-5),
   school:'Queen’s College, Yaba',cls:'SS 2',address:'8 Herbert Macaulay Way, Yaba',lga:'Lagos Mainland',state:'Lagos',p1:['Bisi Adeyemi','Mother','08074440006','bisi.adeyemi@mail.ng'],p2:null,filledBy:'child',
   heard:'Our pastor',promo:'',agree:{participation:1,medical:1,data:1,comms:0,media:0},medical:'None',bursary:null,photo:true,known:{kind:'parent',name:'Funmi Adeyemi',note:'Same surname as a staff member — check it isn’t a conflict'},earlier:0,
   why:'I sing solo in my church choir and want to take Grade 6 singing next summer. I also want to improve my piano for theory.'},
  {id:'a5',first:'Musa',last:'Bello',other:'',dob:'2016-11-09',inst:['Guitar'],level:'Beginner',prog:'Saturday academy',centre:'Lagos main',status:'waitlist',applied:d(-6),
   school:'Dowen College',cls:'Year 5',address:'5 Ajose Adeogun, Victoria Island',lga:'Eti-Osa',state:'Lagos',p1:['Hauwa Bello','Mother','08085550007','hauwa.bello@mail.ng'],p2:['Ibrahim Bello','Father','08085550008'],filledBy:'parent',
   heard:'His sister is a student',promo:'',agree:{participation:1,medical:1,data:1,comms:1,media:1},medical:'None',bursary:{pct:25,why:'Two children at the academy.'},photo:true,known:{kind:'parent',name:'Hauwa Bello',note:'Mother of Aisha Bello (Guitar 2)'},earlier:0,
   why:'Musa watches his sister practise every evening and wants to join her class.'},
  {id:'a6',first:'Grace',last:'Etim',other:'Ekaette',dob:'2015-07-22',inst:['Piano'],level:'Grade 1',prog:'Saturday academy',centre:'Lekki studio',status:'offered',offeredAt:d(-6),applied:d(-9),
   school:'Chrisland School',cls:'Year 6',address:'11 Chevron Drive, Lekki',lga:'Eti-Osa',state:'Lagos',p1:['Mary Etim','Mother','08096660009','mary.etim@mail.ng'],p2:null,filledBy:'parent',
   heard:'Google',promo:'',agree:{participation:1,medical:1,data:1,comms:1,media:1},medical:'None',bursary:null,photo:true,known:null,earlier:0,
   why:'Grace started piano at school and would like more structured lessons.',offerCentre:'Lekki studio · Saturday Piano 1'},
  {id:'a7',first:'Samuel',last:'Obi',other:'',dob:'2018-02-11',inst:['Violin'],level:'Beginner',prog:'Holiday school',centre:'Lagos main',status:'accepted',applied:d(-12),start:'2027-01-18',
   school:'Atlantic Hall',cls:'Year 3',address:'2 Glover Rd, Ikoyi',lga:'Eti-Osa',state:'Lagos',p1:['Ngozi Obi','Mother','08017770010','ngozi.obi@mail.ng'],p2:['Chuka Obi','Father','08017770011'],filledBy:'parent',
   heard:'Staff referral',promo:'',agree:{participation:1,medical:1,data:1,comms:1,media:1},medical:'None',bursary:null,photo:true,known:{kind:'staff',name:'Ngozi Obi',note:'Mother is our safeguarding lead'},earlier:0,
   why:'Samuel wants to start violin in the January holiday school.',pending:['Membership agreement','Joining fee ₦45,000']},
  {id:'a8',first:'Bola',last:'Shittu',other:'',dob:'2011-04-03',inst:['Guitar'],level:'Grade 4',prog:'Saturday academy',centre:'Abuja',status:'rejected',applied:d(-20),
   school:'Loyola Jesuit College',cls:'SS 3',address:'Plot 12, Wuse 2',lga:'AMAC',state:'FCT',p1:['Rasheed Shittu','Father','08028880012','rasheed.shittu@mail.ng'],p2:null,filledBy:'parent',
   heard:'Facebook',promo:'',agree:{participation:1,medical:1,data:1,comms:1,media:0},medical:'None',bursary:null,photo:true,known:null,earlier:0,
   why:'Bola wants exam preparation for Grade 5 guitar.',reason:'Saturday classes clash with his school timetable; told the family we would reopen in September.'},
 ].map(a=>Object.assign(a,{name:a.first+' '+a.last,age:Math.floor((NOW-new Date(a.dob))/31557600000)}));
 return {A};
})();
const APP_ST={new:['new','New'],reviewing:['wait','Reviewing'],audition:['wait','Audition booked'],waitlist:['','Waitlisted'],offered:['wait','Offered'],accepted:['ok','Accepted · 2 steps left'],rejected:['bad','Not offered']};
const agreedAll=a=>['participation','medical','data','comms'].every(k=>a.agree[k]);
function appNotes(a){const n=[];
 if(a.known)n.push(['wait',(a.known.kind==='parent'?'Already with us: ':a.known.kind==='staff'?'Connected to staff: ':'Already a student: ')+a.known.note+'.']);
 if(a.earlier)n.push(['wait','This email has applied '+pl(a.earlier,'time')+' before.']);
 if(a.age<5||a.age>18)n.push(['bad','Age '+a.age+' is outside 5–18.']);
 if(!a.photo)n.push(['wait','No photo yet, so the ID card can’t print. “Ask for something” drafts the request.']);
 if(!agreedAll(a))n.push(['bad','Agreements incomplete: '+['participation','medical','data','comms'].filter(k=>!a.agree[k]).join(', ')+'.']);
 if(a.status==='offered'&&(NOW-a.offeredAt)>5*864e5)n.push(['wait','Offered '+daysAgo(a.offeredAt)+' ago with no answer. A reminder usually gets one.']);
 if(a.medical&&a.medical!=='None')n.push(['info','Medical: '+a.medical+'.']);
 return n;}
COLL.applications=Object.assign({},COLL.applications,{rows:()=>R.A,
 tabs:[['open','To decide','inbox',r=>['new','reviewing','audition','waitlist'].includes(r.status)],['new','New','sparkle',r=>r.status==='new'],['audition','Auditions','calendar-clock',r=>r.status==='audition'],['waitlist','Waitlist','hourglass',r=>r.status==='waitlist'],['offered','Offered','send',r=>r.status==='offered'||r.status==='accepted'],['rejected','Not offered','circle-x',r=>r.status==='rejected'],['all','All','list',()=>true]],
 chips:[['inst','Instrument',r=>r.inst],['prog','Programme',r=>r.prog],['centre','Centre',r=>r.centre],['bursary','Bursary',r=>r.bursary?'Asked for a bursary':'No bursary'],['flag','Flags',r=>appNotes(r).filter(n=>n[0]!=='info').map(n=>n[1].split(':')[0].split(' ').slice(0,3).join(' '))]],
 text:r=>[r.name,r.other,r.p1[0],r.p1[3],r.school,r.inst.join(' '),r.centre].join(' '),
 cols:[['Applicant',r=>avt(r.name,'Age '+r.age+' · '+r.p1[0]+' ('+r.p1[1].toLowerCase()+')')],
  ['Programme',r=>'<span class="kind"><i data-lucide="music"></i>'+r.inst.join(' · ')+'</span><small class="sub2">'+r.prog+' · '+r.centre+'</small>','opt'],
  ['Status',r=>dot(...APP_ST[r.status])],
  ['Flags',r=>{const n=appNotes(r).filter(x=>x[0]!=='info');return n.length?'<span class="flags">'+n.slice(0,3).map(x=>'<i class="fl '+x[0]+'" title="'+esc(x[1])+'"></i>').join('')+'<span>'+pl(n.length,'flag')+'</span></span>':'<span class="age muted">None</span>'},'opt'],
  ['Applied',r=>'<span class="age">'+daysAgo(r.applied)+'</span>','r']],
 panel:r=>({title:r.name,sub:[r.other&&('also '+r.other),'Age '+r.age,r.prog,r.centre].filter(Boolean).join(' · '),
  pills:[dot(...APP_ST[r.status]),'<span class="pill"><i data-lucide="music"></i>'+r.inst.join(' · ')+' · '+r.level+'</span>',r.bursary?'<span class="pill"><i data-lucide="heart-handshake"></i>Bursary '+r.bursary.pct+'%</span>':''],
  notes:appNotes(r),
  tabs:[['app','Application'],['family','Family'],['consent','Agreements'],['msgs','Messages']],
  body:t=>t==='app'?[
    {h:'In their own words',sub:r.filledBy==='child'?'Filled in by '+r.first:'Filled in by a parent or guardian',quote:r.why},
    {h:'Applicant',rows:[['Full name',[r.first,r.other,r.last].filter(Boolean).join(' ')],['Date of birth',new Date(r.dob).toLocaleDateString('en-GB',{day:'numeric',month:'long',year:'numeric'})+' · age '+r.age],['School',r.school+' · '+r.cls],['Lives in',r.address+', '+r.lga+', '+r.state]]},
    {h:'Music',rows:[['Instrument',r.inst.join(', ')],['Level',r.level],['Programme',r.prog],['Centre',r.centre]].concat(r.slot?[['Audition',D.fd(r.slot)+' · '+D.ft(r.slot)+' · Hall']]:[]).concat(r.offerCentre?[['Offered',r.offerCentre]]:[]).concat(r.start?[['Starts',new Date(r.start).toLocaleDateString('en-GB',{weekday:'short',day:'numeric',month:'short'})]]:[])},
    ...(r.pending?[{h:'To confirm the place',sub:'The family was emailed both. The welcome goes when they’re done.',list:r.pending.map(p=>({i:'circle-dashed',t:p,s:'Waiting on the family'}))}]:[]),
    ...(r.bursary?[{h:'Bursary request',rows:[['Asked for',r.bursary.pct+'% of fees'],['Why',r.bursary.why]]}]:[]),
    ...(r.reason?[{h:'Why not offered',rows:[['Told the family',r.reason]]}]:[]),
    {h:'How they found us',rows:[['Heard from',r.heard],['Promo code',r.promo||'None']]}]
   :t==='family'?[
    {h:'Main contact',list:[{i:'user-round',t:r.p1[0],s:r.p1[1]},{i:'phone',t:mask(r.p1[2]),s:'Phone · WhatsApp'},{i:'mail',t:r.p1[3],s:'Email'}]},
    {h:'Second contact',list:r.p2?[{i:'user-round',t:r.p2[0],s:r.p2[1]},{i:'phone',t:mask(r.p2[2]),s:'Phone'}]:[{i:'user-round-x',t:'None given',s:'Ask for one before the first class'}]},
    ...(r.known?[{h:'Already with us',list:[{i:'link',t:r.known.name,s:r.known.note,go:'Open record'}]}]:[])]
   :t==='consent'?[
    {h:'Agreements',sub:agreedAll(r)?'All required agreements given':'Incomplete — the place can’t be confirmed yet',list:[['participation','Taking part'],['medical','Medical and first aid'],['data','How we keep their data'],['comms','Messages from the academy'],['media','Photos and recordings (optional)']].map(k=>({i:r.agree[k[0]]?'circle-check':'circle-dashed',t:k[1],s:r.agree[k[0]]?'Agreed on the form':'Not agreed',tone:r.agree[k[0]]?'':'bad'}))},
    {h:'Medical',rows:[['Conditions and allergies',r.medical]]}]
   :[{h:'Messages',sub:'Emailed to '+r.p1[3]+' and kept on the application',thread:[{who:r.p1[0],at:r.applied,body:r.why}].concat(r.status==='offered'?[{who:'You',mine:true,at:r.offeredAt,body:'Hello Mary, we’re pleased to offer Grace a place in Saturday Piano 1 at our Lekki studio from 10 January. Please reply to accept.'}]:[])}],
  actions:({new:[['Accept','user-check',1],['Book an audition','calendar-plus'],['Waitlist','hourglass'],['Reject','circle-x',0,'d'],['Ask for something','message-square-more'],['Offer another centre','map-pin']],
   reviewing:[['Accept','user-check',1],['Book an audition','calendar-plus'],['Waitlist','hourglass'],['Reject','circle-x',0,'d'],['Ask for something','message-square-more'],['Offer another centre','map-pin']],
   audition:[['Record the result','clipboard-check',1],['Move the audition','calendar-clock'],['Ask for something','message-square-more'],['Reject','circle-x',0,'d']],
   waitlist:[['Accept','user-check',1],['Offer another centre','map-pin'],['Reject','circle-x',0,'d']],
   offered:[['Send a reminder','bell',1],['Ask for something','message-square-more'],['Withdraw the offer','circle-x',0,'d']],
   accepted:[['Resend the agreement and fee','send',1],['Open their record','user-round']],
   rejected:[['Reopen','rotate-ccw',1]]})[r.status]})});

/* ── Students: the record ── */
const ST_ST={active:['ok','Current student'],registering:['wait','Still joining'],roster:['','Roster only'],paused:['','Paused'],left:['','Left'],suspended:['bad','Suspended']};
const RATING={on_track:['ok','On track'],watch:['wait','Watch'],at_risk:['bad','At risk']};
const STU=D.students.map((s,k)=>{const f=famById(s.fam);return Object.assign(s,{
 no:'MAM-'+String(231+k*7).padStart(4,'0'),dob:['2014-02-11','2016-06-03','2013-09-21','2017-01-30','2015-04-17','2012-12-02','2016-08-19','2014-10-05','2013-03-28','2017-07-14'][k%10],
 status:s.status==='watch'?'active':k===9?'registering':'active',rating:s.att<75?'at_risk':s.att<86?'watch':'on_track',
 prog:k%4===3?'Exam preparation':'Saturday academy',joined:['2023-09-09','2024-01-13','2022-09-10','2024-09-14','2023-01-14','2021-09-11','2024-04-20','2022-01-15','2023-04-22','2026-11-28'][k%10],
 inst:s.classes.map(c=>clsById(c).name.replace(/ \d.*| ensemble| Grade.*/,'')),grade:['Grade 2','Grade 1','Grade 4','Beginner','Grade 3','Grade 5','Grade 1','Grade 2','Grade 3','Beginner'][k%10],
 teacher:clsById(s.classes[0]).teacher,school:['Corona School','Greensprings','King’s College','Lekki British','Dowen College','Queen’s College','Chrisland','Atlantic Hall','Loyola Jesuit','Grange School'][k%10],
 medical:k===2?'Asthma — inhaler in bag':k===5?'Wears glasses':'None',collect:[f.guardian,k%2?'Driver: Musa Garba':'Aunt: Tola '+f.sur],consent:{photos:k%3!==1,web:k%3===0,perform:true},
 card:k===9?null:'MAM-'+String(231+k*7).padStart(4,'0'),portal:k%3!==2,notes:k===1?'Prefers lessons in the main hall — anxious in small rooms.':''})});
const ATT_DAYS=n=>Array.from({length:8},(_,i)=>{const t=D.d(-7*i-((NOW.getDay()+1)%7),9);const r=(n*7+i*13)%100;return {t,st:r>n?'absent':r>n-8?'late':'present'}});
COLL.members=Object.assign({},COLL.members,{rows:()=>STU,
 tabs:[['active','Active','users',r=>r.status==='active'],['attention','Needs attention','triangle-alert',r=>r.rating!=='on_track'||r.owed>0],['registering','Registering','clipboard-list',r=>r.status==='registering'],['paused','Paused or left','pause',r=>r.status==='paused'||r.status==='left'],['all','All','list',()=>true]],
 chips:[['class','Class',r=>r.classes.map(c=>clsById(c).name)],['inst','Instrument',r=>r.inst],['prog','Programme',r=>r.prog],['rating','Standing',r=>RATING[r.rating][1]],['centre','Centre',r=>famById(r.fam).centre]],
 sorts:[['name','Name A–Z',(a,b)=>a.name.localeCompare(b.name)],['risk','Most at risk',(a,b)=>a.att-b.att],['owed','Most owed',(a,b)=>b.owed-a.owed],['joined','Newest first',(a,b)=>b.joined.localeCompare(a.joined)]],
 text:r=>[r.name,r.no,famById(r.fam).guardian,famById(r.fam).phone,r.school,r.classes.map(c=>clsById(c).name).join(' ')].join(' '),
 cols:[['Student',r=>avt(r.name,r.no+' · '+famById(r.fam).name)],['Classes',r=>r.classes.map(c=>'<span class="kind">'+clsById(c).name+'</span>').join(' '),'opt'],
  ['Standing',r=>dot(...RATING[r.rating])],
  ['Attendance',r=>'<span class="meter"><i style="width:'+r.att+'%" class="'+(r.att<75?'bad':'')+'"></i></span><span class="age'+(r.att<75?' bad':'')+'">'+r.att+'%</span>','opt'],
  ['Balance',r=>r.owed?'<span class="age bad">'+naira(r.owed)+'</span>':'<span class="age muted">Paid up</span>','r']],
 panel:r=>{const f=famById(r.fam),att=ATT_DAYS(r.att),sibs=STU.filter(x=>x.fam===r.fam&&x.id!==r.id);
  const notes=[];if(r.rating==='at_risk')notes.push(['bad','Missed 3 of the last 5 classes. A call to the family usually helps before it becomes a drop-out.']);if(r.owed)notes.push(['wait',naira(r.owed)+' overdue on '+f.name+'.']);if(r.medical!=='None')notes.push(['info','Medical: '+r.medical+'.']);if(!r.card)notes.push(['wait','No gate card yet. The gate can only find them by name.']);
  return {title:r.name,sub:[r.no,r.prog,f.centre].join(' · '),
  pills:[dot(...ST_ST[r.status]),dot(...RATING[r.rating]),'<span class="pill"><i data-lucide="music"></i>'+r.inst.join(' · ')+' · '+r.grade+'</span>'],
  kpis:[['Attendance',r.att+'%',r.att<75?'bad':''],['Balance',r.owed?naira(r.owed):'₦0',r.owed?'bad':''],['Grade',r.grade,''],['With us since',new Date(r.joined).toLocaleDateString('en-GB',{month:'short',year:'numeric'}),'']],
  notes,
  tabs:[['overview','Overview'],['attendance','Attendance'],['fees','Fees'],['progress','Progress'],['family','Family'],['classes','Classes'],['card','ID card'],['history','History']],
  body:t=>t==='overview'?[
    {h:'Details',action:'Edit',list:[{i:'id-card',t:r.no,s:'Student number'},{i:'cake',t:new Date(r.dob).toLocaleDateString('en-GB',{day:'numeric',month:'long',year:'numeric'}),s:'Date of birth'},{i:'map-pin',t:f.centre,s:'Centre'},{i:'music',t:r.prog+' · '+r.grade,s:'Programme · level'},{i:'calendar-check',t:new Date(r.joined).toLocaleDateString('en-GB',{day:'numeric',month:'long',year:'numeric'}),s:'Joined'}]},
    {h:'Guardian and school',list:[{i:'user-round',t:f.guardian,s:'Parent or guardian'},{i:'phone',t:mask(f.phone),s:'Guardian phone · WhatsApp'},{i:'school',t:r.school,s:'School'}]},
    {h:'Standing',sub:ST_ST[r.status][1]+' since '+new Date(r.joined).toLocaleDateString('en-GB',{month:'short',year:'numeric'}),list:[{i:'pause-circle',t:'Pause',s:'Keeps their place for up to a term'},{i:'graduation-cap',t:'Mark as graduated'},{i:'log-out',t:'Mark as left',s:'Ends billing from the next term'},{i:'ban',t:'Suspend',s:'Stops portal access until reactivated',tone:'bad'}]},
    {h:'Teacher',action:'Change',list:[{i:'user-round-check',t:r.teacher,s:'Main teacher'}]},
    {h:'Safety',list:[{i:'heart-pulse',t:r.medical,s:'Medical and allergies'},...r.collect.map(c=>({i:'shield-check',t:c,s:'Can collect'})),{i:'plus',t:'Change who can collect'}]},
    {h:'Publication consent',action:'Record a decision',list:[['photos','Photos in the academy'],['web','Named on the website'],['perform','Recorded at recitals']].map(k=>({i:r.consent[k[0]]?'circle-check':'circle-x',t:k[1],s:r.consent[k[0]]?'Granted · by '+f.guardian:'Declined — not named publicly',tone:r.consent[k[0]]?'':'bad'}))},
    {h:'Account',list:[{i:r.portal?'smartphone':'smartphone-nfc',t:r.portal?'Uses the student app':'Hasn’t signed in yet',s:r.portal?'Last seen 2 days ago':'Resend the invite'},{i:'key-round',t:'Reset sign-in',s:'They get an emailed code'},{i:'eye',t:'View as student',s:'Recorded against you'}]},
    ...(r.notes?[{h:'Staff notes',sub:'The family doesn’t see these',quote:r.notes}]:[])]
   :t==='attendance'?[{h:'The last 8 Saturdays',sub:r.att+'% this term · '+att.filter(x=>x.st==='absent').length+' absences',table:{cols:['Date','Class','Arrived','Mark'],rows:att.map(x=>[D.fd(x.t),clsById(r.classes[0]).name,x.st==='absent'?'—':x.st==='late'?'09:14':'08:52',x.st==='absent'?dot('bad','Absent'):x.st==='late'?dot('wait','Late'):dot('ok','Present')])}}]
   :t==='fees'?[{h:'Ledger',sub:r.owed?naira(r.owed)+' overdue':'Paid up',table:{cols:['Date','Item','Amount','Balance'],rows:[[ '9 Sept','DOMI Term fees',naira(92500),naira(92500)],['12 Sept','Sibling discount','−'+naira(r.owed?0:9250),naira(r.owed?92500:83250)],...(r.owed?[]:[['20 Sept','Paid by transfer','−'+naira(83250),'₦0']])]}},{h:'Payment plan',list:[{i:'calendar-range',t:r.owed?'Offer a plan':'Not on a plan',s:r.owed?'Split what’s owed into 3 monthly payments':'Pays termly'}]}]
   :t==='progress'?[{h:'Exams and grades',list:/\d/.test(r.grade)?[{i:'award',t:r.grade+' · '+r.inst[0],s:'Passed with merit · June 2026'},{i:'target',t:'Next: '+r.grade.replace(/\d/,m=>+m+1),s:'Entered for March 2027'}]:[{i:'target',t:'Initial grade · '+r.inst[0],s:'Not entered yet — teacher suggests summer 2027'}]},{h:'Repertoire this term',list:[{i:'music-2',t:'Minuet in G',s:'Polishing'},{i:'music-2',t:'Scales: C, G, F major',s:'Secure'},{i:'music-2',t:'Sight-reading set 4',s:'Learning'}]},{h:'Teacher’s last report',quote:'Steady progress. Practises most days; needs to slow down in the hard bars. Ready for the TONI recital.'}]
   :t==='family'?[{h:'Guardians',list:[{i:'user-round',t:f.guardian,s:'Main contact · '+mask(f.phone)},{i:'link',t:'Family account linked',s:'Pays and reads reports in the family app'}]},{h:'Brothers and sisters here',list:sibs.length?sibs.map(x=>({i:'users',t:x.name,s:x.classes.map(c=>clsById(c).name).join(', '),go:'Open'})):[{i:'users',t:'None at the academy'}]}]
   :t==='classes'?[{h:'Timetable',table:{cols:['Day','Time','Class','Room · teacher'],rows:r.classes.map(c=>{const k=clsById(c);return [k.day,String(k.hour).padStart(2,'0')+':00',k.name,k.room+' · '+k.teacher]})}}]
   :t==='card'?[{h:'Cards at the gate',list:r.card?[{i:'qr-code',t:r.card,s:'Secure card · printed 14 Sept'},{i:'refresh-ccw',t:'Lost card — issue a new one'}]:[{i:'id-card',t:'No card yet',s:'Print one from the ID card studio'}]}]
   :[{h:'History',sub:'Everything recorded against this student',list:[{i:'user-plus',t:'Joined '+r.prog,s:new Date(r.joined).toLocaleDateString('en-GB')+' · by Aisha Musa'},{i:'arrow-left-right',t:'Moved to '+clsById(r.classes[0]).name,s:'2 Sept 2026 · by Funmi Adeyemi'},{i:'receipt',t:'DOMI invoice sent',s:'14 Sept 2026 · automatic'}]}],
  actions:[['Message the family','message-circle',1],['Move class','arrow-left-right'],...(r.owed?[['Send a reminder','bell']]:[]),['Take a payment','banknote'],['Print ID card','printer']]}}});

/* ── Registration: entry steps before the first class ── */
const REG_STEPS=[['online','Online form'],['payment','Joining fee'],['agreement','Agreement'],['orientation','Orientation'],['docs','Documents'],['card','ID card']];
const REG=[['Samuel Obi','Ngozi Obi',2,'Aisha Musa','2027-01-18'],['Zara Ahmed','Fatima Ahmed',4,'Aisha Musa','2026-12-12'],['Kelechi Uba','Ada Uba',5,'',''],['Tunde Afolabi','Bose Afolabi',1,'','2027-01-18'],['Chinedu Okeke','Ifeoma Okeke',3,'Ngozi Obi','2026-12-12']]
 .map((r,k)=>({id:'r'+k,name:r[0],guardian:r[1],done:r[2],helper:r[3],start:r[4]}));
COLL.registration={area:'Admissions',title:'Registration',search:'Search students registering…',rows:()=>REG,
 actions:'<a class="lk" href="#"><i data-lucide="list-checks"></i>Edit the steps</a>',
 tabs:[['open','In progress','clipboard-list',r=>r.done<6],['nohelper','No one helping','user-round-x',r=>!r.helper],['done','Ready to start','circle-check',r=>r.done>=5],['all','All','list',()=>true]],
 chips:[],sorts:[['progress','Least done first',(a,b)=>a.done-b.done],['start','Starting soonest',(a,b)=>(a.start||'9').localeCompare(b.start||'9')]],text:r=>r.name+' '+r.guardian,
 cols:[['Student',r=>avt(r.name,r.guardian)],['Steps',r=>'<span class="steps">'+REG_STEPS.map((s,i)=>'<i class="'+(i<r.done?'on':'')+'" title="'+s[1]+'"></i>').join('')+'</span><span class="age">'+r.done+' of 6</span>'],
  ['Next',r=>r.done<6?REG_STEPS[r.done][1]:'Done','opt'],['Helping',r=>r.helper?avt(r.helper):'<span class="age bad">Nobody</span>','opt'],['Starts',r=>r.start?'<span class="mono">'+new Date(r.start).toLocaleDateString('en-GB',{day:'numeric',month:'short'})+'</span>':'<span class="age muted">Not set</span>','r']],
 panel:r=>({title:r.name,sub:r.guardian+(r.start?' · starts '+new Date(r.start).toLocaleDateString('en-GB',{weekday:'short',day:'numeric',month:'short'}):''),
  pills:[dot(r.done>=5?'ok':'wait',r.done+' of 6 steps')],notes:r.helper?[]:[['wait','Nobody is helping this family. Assign someone so the steps get chased weekly.']],
  groups:[{h:'Steps',sub:'A student starts classes the day the last step is done',list:REG_STEPS.map((s,i)=>({i:i<r.done?'circle-check':'circle-dashed',t:s[1],s:i<r.done?'Done':i===r.done?'Next':'Not yet',tone:i===r.done?'next':''}))}],
  actions:[[r.helper?'Change who’s helping':'Assign a helper','user-round-plus',1],['Tick the next step','check'],['Message the family','message-circle']]})};

/* ── Agreements ── */
const MOU_ST={paper:['wait','Paper copy to receive'],awaiting:['wait','To countersign'],family:['','With the family'],none:['bad','Not started'],signed:['ok','Signed']};
const MOU=[['Samuel Obi','Ngozi Obi','family','2026-12-01',''],['Zara Ahmed','Fatima Ahmed','awaiting','2026-11-24','2026-11-26'],['Kelechi Uba','Ada Uba','paper','2026-11-20','2026-11-22'],['Grace Etim','Mary Etim','none','',''],['Femi Bakare','Kunle Bakare','signed','2026-09-02','2026-09-04'],['Zainab Hassan','Ibrahim Hassan','signed','2026-09-01','2026-09-01']]
 .map((r,k)=>({id:'m'+k,name:r[0],guardian:r[1],st:r[2],sent:r[3],fam:r[4]}));
COLL.agreements={area:'Admissions',title:'Agreements',search:'Search students, families…',rows:()=>MOU,
 actions:'<button class="u-btn sm"><i data-lucide="send"></i>Send agreements</button>',
 tabs:[['todo','Needs you','inbox',r=>r.st==='paper'||r.st==='awaiting'],['family','With the family','clock',r=>r.st==='family'],['none','Not started','circle-dashed',r=>r.st==='none'],['signed','Signed','circle-check',r=>r.st==='signed'],['all','All','list',()=>true]],
 chips:[],sorts:[['sent','Oldest first',(a,b)=>(a.sent||'9').localeCompare(b.sent||'9')]],text:r=>r.name+' '+r.guardian,
 cols:[['Student',r=>avt(r.name,r.guardian)],['Status',r=>dot(...MOU_ST[r.st])],['Sent',r=>r.sent?'<span class="mono">'+new Date(r.sent).toLocaleDateString('en-GB',{day:'numeric',month:'short'})+'</span>':'—','opt'],['Family signed',r=>r.fam?'<span class="mono">'+new Date(r.fam).toLocaleDateString('en-GB',{day:'numeric',month:'short'})+'</span>':'—','r']],
 panel:r=>({title:r.name,sub:'Membership agreement · '+r.guardian,pills:[dot(...MOU_ST[r.st])],
  notes:r.st==='paper'?[['wait','The family signed online. They bring the printed copy, signed in ink with a witness. Check it, photograph the signed page, then countersign.']]:[],
  groups:[{h:'Signatures',list:[{i:r.fam?'circle-check':'circle-dashed',t:'Family',s:r.fam?r.guardian+' · '+new Date(r.fam).toLocaleDateString('en-GB'):'Not yet'},{i:r.st==='signed'?'circle-check':'circle-dashed',t:'Witness',s:r.st==='signed'?'Witnessed at home':'Nobody yet — you witness when you countersign'},{i:r.st==='signed'?'circle-check':'circle-dashed',t:'MAM Academy',s:r.st==='signed'?'Funmi Adeyemi · Head of operations':'Not yet'}]},
   {h:'Sent',rows:[['Emailed',r.sent?new Date(r.sent).toLocaleDateString('en-GB')+' to the family':'Not sent'],['Opened',r.fam?'Yes':r.sent?'Not yet':'—']]}],
  actions:({paper:[['Receive the signed copy','file-check',1],['Countersign','pen-line']],awaiting:[['Countersign','pen-line',1],['Open the printable copy','printer']],family:[['Resend the link','send',1],['Receive the signed copy','file-check'],['Copy the link for WhatsApp','link'],['Withdraw','circle-x',0,'d']],none:[['Send the agreement','send',1]],signed:[['Open the printable copy','printer',1]]})[r.st]})};
Object.assign(SUB2COLL,{registration:'registration',agreements:'agreements'});

/* ── panel v2: record parts, KPI strip, several notes, list rows, tables, quotes, threads ── */
const recPanelV1=recPanel;
recPanel=function(p,page){
 if(!p.tabs&&!p.kpis&&!p.notes&&!(p.groups&&p.groups[0]&&!Array.isArray(p.groups[0])))return recPanelV1(p,page);
 const s=cs(page),tab=p.tabs?(p.tabs.some(t=>t[0]===s.rtab)?s.rtab:p.tabs[0][0]):null;
 const groups=p.body?p.body(tab):p.groups;
 const enter=S.enter;S.enter=false;
 const grp=g=>{
  if(Array.isArray(g))g={h:g[0],rows:g[1]};
  let h='<section class="gc"><div class="gc-h"><b>'+esc(g.h)+'</b>'+(g.action?'<button class="lk sm gc-a">'+esc(g.action)+'</button>':'')+'</div>'+(g.sub?'<p class="gc-sub">'+esc(g.sub)+'</p>':'');
  if(g.quote)h+='<blockquote class="gc-q">'+esc(g.quote)+'</blockquote>';
  if(g.rows)h+=g.rows.map(f=>'<div class="gc-r"><small>'+esc(f[0])+'</small><span>'+esc(f[1])+'</span></div>').join('');
  if(g.list)h+='<div class="gl">'+g.list.map(x=>'<div class="gl-r'+(x.tone?' '+x.tone:'')+'">'+ic(x.i||'dot')+'<span class="gl-t"><b>'+esc(x.t)+'</b>'+(x.s?'<small>'+esc(x.s)+'</small>':'')+'</span>'+(x.go?'<span class="gl-go">'+esc(x.go)+ic('chevron-right')+'</span>':'')+'</div>').join('')+'</div>';
  if(g.table)h+='<div class="gt"><table><thead><tr>'+g.table.cols.map(c=>'<th>'+esc(c)+'</th>').join('')+'</tr></thead><tbody>'+g.table.rows.map(r=>'<tr>'+r.map(c=>'<td>'+(String(c).startsWith('<')?c:esc(c))+'</td>').join('')+'</tr>').join('')+'</tbody></table></div>';
  if(g.thread)h+='<ol class="thread th-list">'+g.thread.map(m=>'<li class="msg'+(m.mine?' mine':'')+'"><span class="u-av mav">'+ini(m.mine?ME.name:m.who)+'</span><div class="mb"><div class="meta"><b>'+esc(m.who)+'</b><span>'+ago(m.at)+' ago</span></div><p>'+esc(m.body)+'</p></div></li>').join('')+'</ol>';
  return h+'</section>'};
 const nt={bad:'triangle-alert',wait:'info',info:'heart-pulse'};
 return '<aside class="panel rec'+(enter?' enter':'')+(S.full?' full':'')+'" aria-label="'+esc(p.title)+'"><div class="pn-b">'+
  '<header class="pn-top"><div class="pn-tt"><h2>'+esc(p.title)+'</h2><p>'+esc(p.sub)+'</p></div><button class="ap-btn" data-a="expand" aria-pressed="'+!!S.full+'" aria-label="'+(S.full?'Back to side panel':'Expand to full page')+'">'+ic(S.full?'minimize-2':'maximize-2')+'</button><button class="ap-btn" data-crec-close aria-label="Close">'+ic('x')+'</button></header>'+
  '<div class="pn-pills">'+p.pills.filter(Boolean).map(x=>x.startsWith('<span class="sd')?x.replace('<span class="sd','<span class="pill'):x).join('')+'</div>'+
  (p.kpis?'<div class="kp">'+p.kpis.map(k=>'<div><small>'+esc(k[0])+'</small><b class="'+k[2]+'">'+esc(k[1])+'</b></div>').join('')+'</div>':'')+
  ((p.notes||[]).length?'<div class="nts">'+p.notes.map(n=>'<div class="nt '+n[0]+'">'+ic(nt[n[0]]||'info')+'<span>'+esc(n[1])+'</span></div>').join('')+'</div>':'')+
  (p.tabs?'<nav class="rtabs" role="tablist" aria-label="Part of the record">'+p.tabs.map(t=>'<button role="tab" aria-selected="'+(t[0]===tab)+'" class="'+(t[0]===tab?'on':'')+'" data-rtab="'+t[0]+'">'+esc(t[1])+'</button>').join('')+'</nav>':'')+
  groups.map(grp).join('')+
  '</div><footer class="pn-f"><div class="pn-row dec">'+p.actions.slice(0,2).map(a=>'<button class="u-btn'+(a[2]?'':a[3]==='d'?' d':' t')+'" data-cact="'+esc(a[0])+'">'+ic(a[1])+esc(a[0])+'</button>').join('')+
  (p.actions.length>2?'<button class="ap-btn more" data-ddo="cmore" aria-haspopup="menu" aria-expanded="false" aria-label="More actions">'+ic('ellipsis')+'</button>':'')+'</div></footer></aside>';
};
document.addEventListener('click',e=>{const b=e.target.closest('[data-rtab]');if(!b)return;e.stopPropagation();const page=curColl();if(!page)return;cs(page).rtab=b.dataset.rtab;render();const pb=$('.pn-b');if(pb){const t=$('.rtabs');pb.scrollTop=Math.min(pb.scrollTop,t?t.offsetTop-12:0)}},true);

/* ── Aligned with what mam-academy already has (api/modules/admissions/lib: admission-model, admission-decide):
   one admission record for every kind (Year-round, Summer, Scholars Initiative, Faculty, Bursary), the same stages
   (Application received → Under review → Assessment → Decision → Offer accepted → Enrolled, or Closed with a reason),
   the readiness checklist ("5 of 7 ready", each open item naming its fix), decline reasons with the sentence the
   family reads, the admission letter (issued, viewed, answered), mode (in person / online) and guardian scopes. ── */
const KINDS={student:'Year-round',summer:'Summer',scholarship:'Scholars Initiative',instructor:'Faculty',bursary:'Bursary'};
const STEPS={student:[['submitted','Application received'],['under_review','Under review'],['assessment','Assessment'],['decision_made','Decision'],['offer_accepted','Offer accepted'],['enrolled','Enrolled']],
 summer:[['submitted','Application received'],['under_review','Under review'],['decision_made','Decision'],['enrolled','Enrolled']],
 scholarship:[['submitted','Application received'],['under_review','With the committee'],['assessment','Interview'],['decision_made','Decision'],['offer_accepted','Award accepted']],
 instructor:[['submitted','Application received'],['under_review','With the faculty panel'],['assessment','Interview'],['decision_made','Decision'],['enrolled','Joined the faculty']],
 bursary:[['submitted','Request received'],['under_review','Under review'],['decision_made','Decision']]};
const DECLINE=[['capacity','No place left this intake','Every place in the class this intake is taken.'],['level','Not the right level yet','The assessment showed the course would not be the right level yet.'],['schedule','The timetable does not fit','The class times this intake do not fit the times you told us you can attend.'],['incomplete','The application is incomplete','The application is missing information we asked for, and we could not reach you to complete it.'],['other','Another reason (write it)','']];
const ADM_SLA={submitted:2,under_review:5,assessment:7,decision_made:7};
const ST_MAP={new:['submitted',null],reviewing:['under_review',null],audition:['assessment',null],waitlist:['decision_made','waitlist'],offered:['decision_made','offer'],accepted:['offer_accepted','offer'],rejected:['closed','declined']};
R.A.forEach((a,k)=>{const m=ST_MAP[a.status];a.stage=m[0];a.outcome=m[1];a.kind=['student','student','student','scholarship','student','student','summer','student'][k];
 a.ref='ADM-26-'+String(412+k*3).padStart(4,'0');a.mode=k===1?'Online':'In person';a.cur=a.mode==='Online'?'USD':'NGN';
 a.fee=['unpaid','paid','paid','waived','paid','paid','paid','claim'][k];a.dup=k===4?1:0;a.cohort=k===4?{t:'Saturday Guitar 1',f:12,c:12}:{t:a.inst[0]+' 1 · Saturday',f:6+k,c:12};
 a.course=['student','summer'].includes(a.kind)&&['assessment','decision_made','offer_accepted'].includes(a.stage)?a.inst[0]+' · '+(a.level.match(/Grade \d/)||['Grade 1'])[0]:null;
 if(a.stage==='decision_made'&&a.outcome==='offer'){a.letter={ref:'MAM/OFF/26/0'+(180+k),issued:a.offeredAt,viewed:3,answered:null};a.deposit={amt:45000,paid:false}}
 if(a.stage==='offer_accepted'){a.letter={ref:'MAM/OFF/26/0'+(180+k),issued:D.d(-9),viewed:5,answered:'Accepted'};a.deposit={amt:45000,paid:false}}
 a.closedReason=a.stage==='closed'?'schedule':null;
 a.stageAt=a.stage==='submitted'?a.applied:D.d(-Math.max(1,Math.round((NOW-a.applied)/864e5)-2));});
let stageLabel=a=>a.stage==='closed'?(a.kind==='scholarship'?'Not awarded this time':'Not offered a place this time'):a.stage==='decision_made'?(a.outcome==='waitlist'?'On the waiting list':a.kind==='scholarship'?'Award offered':'Place offered'):a.stage==='offer_accepted'?(a.deposit&&!a.deposit.paid?'Offer accepted, deposit due':'Offer accepted'):(STEPS[a.kind].find(s=>s[0]===a.stage)||[,a.stage])[1];
let stageTone=a=>a.stage==='closed'?'bad':a.stage==='enrolled'||a.stage==='offer_accepted'?'ok':a.stage==='submitted'?'new':'wait';
const overdue=a=>{const s=ADM_SLA[a.stage];return s&&(NOW-a.stageAt)/864e5>s};
function readiness(a){const it=[],add=(k,l,st,d,fix)=>it.push({k,l,st,d,fix});const minor=a.age<18;
 add('identity','Identity clear','ok','No other person holds this email.');
 add('guardian','Guardian',minor?'ok':'na',minor?'Named on the application: '+a.p1[0]+'.':'An adult applying for themself.');
 const un=!('media' in a.agree)||a.agree.media===undefined;add('consents','Consents answered',a.agree.media===0&&a.agree.comms===0?'todo':'ok',a.agree.comms===0?'Messages from the academy not answered. A no is an answer; a blank is not.':'Photos and recordings both answered.',a.agree.comms===0?'Ask family':null);
 add('fee','Registration fee',{paid:'ok',waived:'ok',claim:'wait',unpaid:'todo'}[a.fee],{paid:'Paid.',waived:'Waived, with the reason on the application.',claim:'Recorded at the office; waiting for a second check.',unpaid:'Not paid. Record a payment that arrived, or a waiver with a reason.'}[a.fee],a.fee==='unpaid'?'Record waiver':a.fee==='claim'?'Check payment':null);
 if(a.deposit)add('deposit','Acceptance deposit',a.deposit.paid?'ok':'wait',naira(a.deposit.amt)+(a.deposit.paid?' paid.':' due. The family pays online or at the office.'),a.deposit.paid?null:'Check payment');
 add('assessment','Assessment',a.stage==='assessment'?'wait':['submitted','under_review'].includes(a.stage)&&!a.course?'todo':'ok',a.stage==='assessment'?'Booked for '+D.fd(a.slot)+' — waiting for it to happen.':['submitted','under_review'].includes(a.stage)?a.inst[0]+' at '+a.level.toLowerCase()+': the assessment places them.':'Held.',['submitted','under_review'].includes(a.stage)?'Book assessment':null);
 add('placement','Placement chosen',a.course?'ok':'todo',a.course||'No course yet. Choose one in the offer.',a.course?null:'Choose placement');
 add('capacity','A seat in the class',a.cohort.f>=a.cohort.c?'todo':'ok',a.cohort.t+': '+a.cohort.f+' of '+a.cohort.c+' taken'+(a.cohort.f>=a.cohort.c?' — full.':', '+(a.cohort.c-a.cohort.f)+' left.'),a.cohort.f>=a.cohort.c?'Put on waiting list':null);
 add('duplicates','No duplicate',a.dup?'todo':'ok',a.dup?'1 other open application for the same learner.':'No other open application for this learner.',a.dup?'Close duplicate':null);
 return it;}
COLL.applications.tabs=[['open','To decide','inbox',r=>['submitted','under_review','assessment'].includes(r.stage)||r.outcome==='waitlist'],['submitted','Received','sparkle',r=>r.stage==='submitted'],['assessment','Assessment','calendar-clock',r=>r.stage==='assessment'],['decided','Offers out','send',r=>r.outcome==='offer'&&r.stage!=='enrolled'],['waitlist','Waiting list','hourglass',r=>r.outcome==='waitlist'],['closed','Closed','circle-x',r=>r.stage==='closed'],['all','All','list',()=>true]];
COLL.applications.chips=[['kind','Kind',r=>KINDS[r.kind]],['inst','Instrument',r=>r.inst],['mode','Mode',r=>r.mode],['centre','Centre',r=>r.centre],['ready','Readiness',r=>readiness(r).some(i=>i.st==='todo')?'Something to fix':'Ready'],['late','Promise',r=>overdue(r)?'Past the promise':'On time']];
COLL.applications.sorts=[['old','Waiting longest',(a,b)=>a.stageAt-b.stageAt],['new','Newest first',(a,b)=>b.applied-a.applied],['name','Name A–Z',(a,b)=>a.name.localeCompare(b.name)]];
COLL.applications.text=r=>[r.name,r.other,r.ref,r.p1[0],r.p1[3],r.school,r.inst.join(' '),r.centre,KINDS[r.kind]].join(' ');
COLL.applications.cols=[['Applicant',r=>avt(r.name,r.ref+' · age '+r.age)],
 ['Kind',r=>'<span class="kind">'+KINDS[r.kind]+'</span><small class="sub2">'+r.inst.join(' · ')+' · '+r.mode+'</small>','opt'],
 ['Stage',r=>dot(stageTone(r),stageLabel(r))+(overdue(r)?'<small class="sub2 bad">Past the promise</small>':'')],
 ['Ready',r=>{const it=readiness(r).filter(i=>i.st!=='na'),ok=it.filter(i=>i.st==='ok').length;return '<span class="steps">'+it.map(i=>'<i class="'+(i.st==='ok'?'on':i.st==='todo'?'bad':'')+'"></i>').join('')+'</span><span class="age">'+ok+'/'+it.length+'</span>'},'opt'],
 ['In stage',r=>'<span class="age'+(overdue(r)?' bad':'')+'">'+daysAgo(r.stageAt)+'</span>','r']];
const appPanel0=COLL.applications.panel;
COLL.applications.panel=r=>{const p=appPanel0(r),it=readiness(r),live=it.filter(i=>i.st!=='na'),ok=live.filter(i=>i.st==='ok').length,steps=STEPS[r.kind];
 const cur=r.stage==='closed'?steps.length:steps.findIndex(s=>s[0]===r.stage);
 p.sub=[r.ref,KINDS[r.kind],'Age '+r.age,r.mode==='Online'?'Online':r.centre].join(' · ');
 p.pills=[dot(stageTone(r),stageLabel(r)),'<span class="pill"><i data-lucide="music"></i>'+r.inst.join(' · ')+' · '+r.level+'</span>',r.mode==='Online'?'<span class="pill"><i data-lucide="globe"></i>Online · fees in '+r.cur+'</span>':'',r.bursary?'<span class="pill"><i data-lucide="heart-handshake"></i>Bursary '+r.bursary.pct+'%</span>':''];
 p.stepper={steps:steps.map((s,i)=>({l:s[1],st:i<cur?'done':i===cur?'now':'next'})).concat(r.stage==='closed'?[{l:stageLabel(r),st:'out'}]:[]),sla:ADM_SLA[r.stage]?(overdue(r)?'Past the promise: '+daysAgo(r.stageAt)+' in this stage (promise '+ADM_SLA[r.stage]+' days)':'In this stage '+daysAgo(r.stageAt)+' · promise '+ADM_SLA[r.stage]+' days'):''};
 p.tabs=[['app','Application'],['ready','Ready '+ok+'/'+live.length],['family','Family'],['consent','Agreements'],['letter','Letter'],['msgs','Messages']];
 const b0=p.body;p.body=t=>t==='ready'?[{h:ok+' of '+live.length+' ready',sub:'What has to be true before a place can be confirmed',list:it.map(i=>({i:{ok:'circle-check',todo:'circle-alert',wait:'clock',na:'minus'}[i.st],t:i.l,s:i.d,tone:i.st==='todo'?'bad':i.st==='na'?'na':'',go:i.fix}))}]
  :t==='letter'?[r.letter?{h:'Admission letter',sub:r.letter.ref,list:[{i:'file-text',t:'Issued '+D.fd(r.letter.issued),s:'Signed by Funmi Adeyemi, Head of operations'},{i:'eye',t:'Opened '+pl(r.letter.viewed,'time'),s:'Last opened yesterday'},{i:r.letter.answered?'circle-check':'clock',t:r.letter.answered?'Answered: '+r.letter.answered:'Not answered yet',s:r.letter.answered?'':'The offer lapses on '+D.fd(D.d(7))}]}
   :{h:'Admission letter',list:[{i:'file-text',t:'No letter yet',s:'It’s issued with the decision'}]}].concat(r.stage==='closed'?[{h:'Why not offered',sub:'The sentence the family read',quote:DECLINE.find(x=>x[0]===r.closedReason)[2]}]:[])
  :b0(t);
 const acts={submitted:[['Start the review','eye',1],['Book an assessment','calendar-plus'],['Make an offer','user-check'],['Waitlist','hourglass'],['Decline','circle-x',0,'d'],['Ask the family','message-square-more'],['Close as duplicate','copy-x']],
  under_review:[['Make an offer','user-check',1],['Book an assessment','calendar-plus'],['Waitlist','hourglass'],['Decline','circle-x',0,'d'],['Ask the family','message-square-more']],
  assessment:[['Record the result','clipboard-check',1],['Move the assessment','calendar-clock'],['Ask the family','message-square-more'],['Decline','circle-x',0,'d']],
  decision_made:r.outcome==='waitlist'?[['Make an offer','user-check',1],['Offer another class','arrow-left-right'],['Decline','circle-x',0,'d']]:[['Send a reminder','bell',1],['Resend the letter','send'],['Withdraw the offer','circle-x',0,'d']],
  offer_accepted:[['Check the deposit','banknote',1],['Enrol now','user-plus'],['Resend the letter','send']],closed:[['Reopen','rotate-ccw',1]]};
 p.actions=acts[r.stage]||p.actions;
 if(r.dup)p.notes=[['bad','Possible duplicate: another open application for '+r.first+'. Decide which to keep first.']].concat(p.notes);
 return p;};
/* decline: the reasons and the sentence the family reads */
const cmore0=MENUS.cmore;
MENUS.cmore=b=>{const m=cmore0(b),page=curColl();if(page!=='applications')return m;const r=R.A.find(x=>x.id===cs(page).sel);
 m.items=m.items.map(x=>x.id==='Decline'?Object.assign(x,{sub:{title:'Why — the family reads the sentence',items:DECLINE.map(d=>({id:d[0],label:d[1],desc:d[2]})),onPick:(id,x)=>toast('Declined · '+r.name+' · '+x.label.toLowerCase())}}):x);return m;};
/* stepper inside the record panel */
const recPanel2=recPanel;
recPanel=function(p,page){let h=recPanel2(p,page);if(p.stepper){const st='<div class="stp"><ol>'+p.stepper.steps.map(s=>'<li class="'+s.st+'"><i></i><span>'+esc(s.l)+'</span></li>').join('')+'</ol>'+(p.stepper.sla?'<p class="'+(/Past/.test(p.stepper.sla)?'bad':'')+'">'+esc(p.stepper.sla)+'</p>':'')+'</div>';h=h.replace('<div class="pn-pills">',st+'<div class="pn-pills">')}return h};

/* ── Students: the live statuses, guardian scopes, onboarding, mastery, this week ── */
const LIVE_ST={active:['ok','Current student'],registering:['wait','Still joining'],roster:['','Roster only'],suspended:['bad','Suspended']};
STU.forEach((s,k)=>{if(k===7)s.status='roster';s.scope=k%5===4?'billing_only':'full';s.mastery=[['Technique',62+k*3%30],['Reading',55+k*7%40],['Theory',48+k*5%45],['Performance',70+k*2%25]]});
const memPanel0=COLL.members.panel;
COLL.members.tabs[0]=['active','Current','users',r=>r.status==='active'];
COLL.members.tabs.splice(3,1,['roster','Roster only','list-x',r=>r.status==='roster']);
COLL.members.panel=r=>{const p=memPanel0(r),f=famById(r.fam);p.pills[0]=dot(...LIVE_ST[r.status]);
 const b0=p.body;p.body=t=>{const g=b0(t);
  if(t==='overview'){g.splice(2,0,{h:'This week',list:[{i:'calendar',t:clsById(r.classes[0]).name+' · '+clsById(r.classes[0]).day+' '+String(clsById(r.classes[0]).hour).padStart(2,'0')+':00',s:clsById(r.classes[0]).room+' · '+r.teacher},{i:'clipboard-list',t:'Practice log: 4 of 5 days',s:'Last entry yesterday'},{i:'file-check',t:'Theory worksheet 6',s:'Due Friday · not handed in'}]})}
  if(t==='family'){g[0]={h:'Guardians',sub:'Consent is per guardian, not per child',list:[{i:'user-round',t:f.guardian,s:'Parent · '+(r.scope==='full'?'Full access · pays the bills':'Billing only · sees invoices, not reports')},{i:'phone',t:mask(f.phone),s:'WhatsApp · prefers messages after 4pm'},{i:'link',t:'Family account linked',s:'Pays and reads reports in the family app'}]}}
  if(t==='progress'){g.unshift({h:'Mastery',sub:'From lesson marks this term',bars:r.mastery})}
  return g};
 if(r.status==='registering')p.notes.unshift(['wait','Still joining: 4 of 6 entry steps done. Starts the day the last one is done.']);
 if(r.status==='roster')p.notes.unshift(['info','Roster only: in a class list but has no student account. Invite the family to make one.']);
 return p};
const recPanel3=recPanel;
recPanel=function(p,page){let h=recPanel3(p,page);return h.replace(/<section class="gc"><div class="gc-h"><b>Mastery<\/b><\/div>(<p class="gc-sub">[^<]*<\/p>)?/,m=>m)};
/* mastery bars: render groups with .bars */
const grpBars=g=>'<div class="mb2">'+g.bars.map(b=>'<div><span>'+esc(b[0])+'</span><span class="meter wide"><i style="width:'+b[1]+'%"></i></span><b>'+b[1]+'%</b></div>').join('')+'</div>';
const recPanel4=recPanel;
recPanel=function(p,page){if(p.body){const b=p.body;p.body=t=>b(t).map(g=>g.bars?Object.assign({},g,{quote:null,rows:null,list:null,_bars:grpBars(g)}):g)}let h=recPanel4(p,page);
 (p.body?p.body(cs(page).rtab||(p.tabs&&p.tabs[0][0])):[]).forEach(g=>{if(g._bars)h=h.replace('<b>'+esc(g.h)+'</b></div>'+(g.sub?'<p class="gc-sub">'+esc(g.sub)+'</p>':''),'<b>'+esc(g.h)+'</b></div>'+(g.sub?'<p class="gc-sub">'+esc(g.sub)+'</p>':'')+g._bars)});return h};
