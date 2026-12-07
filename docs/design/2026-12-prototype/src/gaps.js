/* ── Gaps filled, from what dedicated music-school systems cover:
   Instruments (loans, serials, condition, repairs), Rooms (practice-room bookings, equipment, use),
   Exams (ABRSM/Trinity entries with family approval, accompanist, fee and result) and Expenses
   (spending with receipts, two admins over ₦50,000). Each connects to the portals. ── */

/* ── nav ── */
(function(){const T=NAV.find(g=>g[0]==='Teaching')[1];
 T.push(['resources','Rooms and instruments','piano',{subs:[['rooms','Rooms'],['instruments','Instruments']]}]);
 const P=T.find(x=>x[0]==='progress');P[3].subs.push(['exams','Exams']);
 const M=NAV.find(g=>g[0]==='Money')[1][0];M[3].subs.splice(3,0,['expenses','Expenses'])})();

/* ── Instruments ── */
const INSTR=[
 {id:'in1',name:'Yamaha P-45 keyboard',kind:'Keyboard',serial:'YP45-118204',cond:'Good',st:'out',who:'Ngozi Eze',since:D.d(-60),due:dayDate(2,5),dep:40000},
 {id:'in2',name:'Violin 3/4 · Stentor II',kind:'Violin',serial:'ST-34-0592',cond:'Good',st:'out',who:'Tobi Bakare',since:D.d(-90),due:dayDate(-1,5),dep:25000},
 {id:'in3',name:'Classical guitar · Admira',kind:'Guitar',serial:'AD-CL-2231',cond:'Fair',st:'out',who:'Aisha Bello',since:D.d(-30),due:dayDate(4,5),dep:20000},
 {id:'in4',name:'Violin 1/2 · Stentor I',kind:'Violin',serial:'ST-12-1180',cond:'Needs repair',st:'repair',who:'',since:D.d(-8),due:null,dep:25000,note:'Bridge cracked · with Lagos Strings Workshop, back 18 Dec'},
 {id:'in5',name:'Practice pad and sticks',kind:'Drums',serial:'—',cond:'Good',st:'in',who:'',since:null,due:null,dep:5000},
 {id:'in6',name:'Classical guitar · Yamaha C40',kind:'Guitar',serial:'YC40-77812',cond:'Good',st:'in',who:'',since:null,due:null,dep:20000},
 {id:'in7',name:'Cello 1/2 · Primavera',kind:'Cello',serial:'PV-C12-0088',cond:'Good',st:'in',who:'',since:null,due:null,dep:45000},
 {id:'in8',name:'Yamaha PSR-E373 keyboard',kind:'Keyboard',serial:'PSR-373-5521',cond:'Fair',st:'out',who:'Chidi Okonkwo',since:D.d(-120),due:dayDate(-3,5),dep:40000}];
const inLate=i=>i.st==='out'&&i.due&&i.due<NOW;
COLL.instruments={area:'Rooms and instruments',title:'Instruments',search:'Search instruments, serials, students…',rows:()=>INSTR,
 actions:'<button class="u-btn sm" data-innew>'+ic('plus')+'Add an instrument</button>',
 stats:()=>[['On loan',String(INSTR.filter(i=>i.st==='out').length),INSTR.filter(inLate).length?pl(INSTR.filter(inLate).length,'past its return date','past their return date'):'All due back on time',INSTR.filter(inLate).length?'bad':''],['On the shelf',String(INSTR.filter(i=>i.st==='in').length),'Ready to lend',''],['Deposits held',naira(INSTR.filter(i=>i.st==='out').reduce((n,i)=>n+i.dep,0)),'Returned when the instrument comes back','']],
 tabs:[['all','All','guitar',()=>true],['out','On loan','arrow-up-right',i=>i.st==='out'],['in','On the shelf','archive',i=>i.st==='in'],['repair','Being repaired','wrench',i=>i.st==='repair'||i.cond==='Needs repair']],
 chips:[['kind','Kind',i=>i.kind]],sorts:[['due','Due back first',(a,b)=>(a.due||9e15)-(b.due||9e15)],['name','A–Z',(a,b)=>a.name.localeCompare(b.name)]],
 text:i=>i.name+' '+i.serial+' '+i.who+' '+i.kind,
 cols:[['Instrument',i=>'<b>'+esc(i.name)+'</b><span class="kind">'+esc(i.serial)+'</span>'],['With',i=>i.who?avt(i.who):'<span class="age">'+(i.st==='repair'?'Workshop':'On the shelf')+'</span>'],
  ['Due back',i=>i.st==='out'?'<span class="age'+(inLate(i)?' bad':'')+'">'+D.fd(i.due)+(inLate(i)?' · late':'')+'</span>':'<span class="age">—</span>'],['Condition',i=>dot(i.cond==='Good'?'ok':i.cond==='Fair'?'wait':'bad',i.cond)],['Deposit',i=>'<span class="mono">'+naira(i.dep)+'</span>','r']],
 panel:i=>({title:i.name,sub:i.kind+' · '+i.serial,pills:[dot(i.st==='out'?(inLate(i)?'bad':'ok'):i.st==='repair'?'wait':'',i.st==='out'?(inLate(i)?'Late back':'On loan'):i.st==='repair'?'Being repaired':'On the shelf')],
  notes:[inLate(i)?['bad','Was due back '+D.fd(i.due)+'. A friendly reminder goes to the family; the deposit is never kept without a conversation first.']:null,i.note?['',i.note]:null].filter(Boolean),
  groups:[{h:'Loan',rows:i.st==='out'?[['With',i.who],['Since',D.fd(i.since)],['Due back',D.fd(i.due)],['Deposit',naira(i.dep)+' · held']]:[['Status',i.st==='repair'?'At the workshop':'Ready to lend'],['Deposit to ask',naira(i.dep)]]},{h:'Instrument',rows:[['Kind',i.kind],['Serial',i.serial],['Condition',i.cond]]}],
  actions:i.st==='out'?[['Mark returned','undo-2',1],['Extend the loan','calendar-plus'],['Remind the family','bell'],['Send for repair','wrench']]:i.st==='repair'?[['Back from repair','circle-check',1]]:[['Lend it','arrow-up-right',1],['Send for repair','wrench'],['Retire it','archive',0,'d']]})};
SUB2COLL.instruments='instruments';SUB2COLL.resources='rooms';
const onlyKids=()=>STU.filter(s=>s.status!=='left').map(s=>s.name);
PACT.instruments={
 'Lend it':i=>Modal.open({title:'Lend the '+i.name,sub:'The family signs for it in their portal',fields:[{id:'s',l:'Student',type:'select',req:1,opts:onlyKids()},{id:'d',l:'Due back',type:'select',req:1,v:'term',opts:[['term','End of term · 13 Dec'],['next','End of next term · 27 Mar'],['year','End of the year · 17 Jul']]},{id:'dep',l:'Deposit',v:naira(i.dep),help:'Added to the family’s next invoice as a separate line. Refunded on return.'}],submit:'Lend it',
  onSave:v=>{Object.assign(i,{st:'out',who:v.s,since:new Date(NOW),due:v.d==='term'?dayDate(1,6):v.d==='next'?new Date('2027-03-27'):new Date('2027-07-17')});render();toast(i.name+' lent to '+v.s+' · the family will sign for it')}}),
 'Mark returned':i=>Modal.open({title:'Returned: '+i.name,sub:'From '+i.who,fields:[{id:'c',l:'Condition now',type:'select',req:1,v:i.cond,opts:['Good','Fair','Needs repair']},{id:'dep',l:'Deposit',type:'select',req:1,v:'refund',opts:[['refund','Refund in full ('+naira(i.dep)+')'],['talk','Hold it and talk to the family first']]}],submit:'Mark returned',
  onSave:v=>{const was=i.who;Object.assign(i,{st:v.c==='Needs repair'?'repair':'in',who:'',cond:v.c,due:null});render();toast('Back on the shelf · '+(v.dep==='refund'?'deposit refund queued for '+was+'’s family':'deposit held; a conversation is in the inbox'))}}),
 'Extend the loan':i=>{const was=i.due;i.due=new Date(i.due.getTime()+28*864e5);render();toast('Extended to '+D.fd(i.due),()=>{i.due=was;render()})},
 'Remind the family':i=>toast('Friendly reminder sent to '+i.who.split(' ')[0]+'’s family'),
 'Send for repair':i=>Modal.open({title:'Send for repair',fields:[{id:'w',l:'What’s wrong',type:'textarea',req:1},{id:'s',l:'Workshop',v:'Lagos Strings Workshop'}],submit:'Send',onSave:v=>{Object.assign(i,{st:'repair',cond:'Needs repair',note:v.w+' · with '+v.s});render();toast('Logged as being repaired')}}),
 'Back from repair':i=>{Object.assign(i,{st:'in',cond:'Good',note:''});render();toast(i.name+' is back on the shelf')},
 'Retire it':i=>{const k=INSTR.indexOf(i);INSTR.splice(k,1);cs('instruments').sel=null;render();toast('Retired',()=>{INSTR.splice(k,0,i);render()})}};
document.addEventListener('click',e=>{if(!e.target.closest('[data-innew]'))return;e.preventDefault();e.stopPropagation();Modal.open({title:'Add an instrument',fields:[{id:'n',l:'Name',req:1,ph:'Violin 1/4 · Stentor I'},{id:'k',l:'Kind',type:'select',req:1,half:1,opts:['Keyboard','Violin','Cello','Guitar','Drums','Other']},{id:'s',l:'Serial number',half:1},{id:'dep',l:'Deposit (₦)',v:'20000',half:1}],submit:'Add',onSave:v=>{INSTR.push({id:'in'+Date.now(),name:v.n,kind:v.k,serial:v.s||'—',cond:'Good',st:'in',who:'',dep:+v.dep||0});render();toast(v.n+' added')}})},true);

/* ── Rooms and practice-room bookings ── */
const ROOMS=[{id:'r1',name:'Room 1',cap:4,equip:'Upright piano',book:true},{id:'r2',name:'Room 2',cap:10,equip:'Grand piano · 4 keyboards',book:true},{id:'r3',name:'Room 3',cap:2,equip:'Upright piano',book:true},{id:'r4',name:'Room 4',cap:12,equip:'Guitar amps · 12 chairs',book:false},{id:'r5',name:'Studio',cap:8,equip:'Drum kit · 6 pads · recording desk',book:true},{id:'r6',name:'Hall',cap:180,equip:'Stage · PA · grand piano',book:false}];
const BOOKS=[{id:'b1',room:'Room 1',w:1,day:5,hour:13,who:'Tolu Adebayo',why:'Practice'},{id:'b2',room:'Room 3',w:1,day:5,hour:10,who:'Zainab Hassan',why:'Practice'},{id:'b3',room:'Studio',w:1,day:5,hour:16,who:'Femi Bakare',why:'Practice'},{id:'b4',room:'Room 1',w:1,day:2,hour:16,who:'Mrs Adaeze Nnaji',why:'Exam prep · Grade 3'}];
const roomUse=r=>{const ss=sessionsOf(0).filter(s=>s.room===r.name&&!s.cancelled).length,bk=BOOKS.filter(b=>b.room===r.name).length,open=7*0+ (6+6+6)/*Wed,Sat,Sun hours open*/;return Math.min(100,Math.round((ss+bk)/open*100))};
COLL.rooms={area:'Rooms and instruments',title:'Rooms',search:'Search rooms…',rows:()=>ROOMS,
 actions:'<button class="u-btn sm" data-rmbook>'+ic('calendar-plus')+'Book a room</button>',
 stats:()=>[['Practice bookings',String(BOOKS.length),'Next 7 days',''],['Bookable rooms',String(ROOMS.filter(r=>r.book).length)+' of '+ROOMS.length,'Families can book from their portal',''],['Busiest',ROOMS.slice().sort((a,b)=>roomUse(b)-roomUse(a))[0].name,roomUse(ROOMS.slice().sort((a,b)=>roomUse(b)-roomUse(a))[0])+'% of opening hours','']],
 tabs:[['all','All','door-open',()=>true],['book','Bookable for practice','calendar-check',r=>r.book]],chips:[],sorts:[['name','A–Z',(a,b)=>a.name.localeCompare(b.name)],['use','Busiest first',(a,b)=>roomUse(b)-roomUse(a)]],
 text:r=>r.name+' '+r.equip,
 cols:[['Room',r=>'<b>'+esc(r.name)+'</b><span class="kind">'+esc(r.equip)+'</span>'],['Holds',r=>String(r.cap)],['Practice',r=>r.book?dot('ok','Bookable'):dot('','Classes only')],['Booked',r=>pl(BOOKS.filter(b=>b.room===r.name).length,'booking')],['Use',r=>'<span class="meter"><i style="width:'+roomUse(r)+'%"></i></span><span class="age">'+roomUse(r)+'%</span>','r']],
 panel:r=>({title:r.name,sub:r.equip,pills:[r.book?dot('ok','Bookable for practice'):dot('','Classes only')],notes:[],
  groups:[{h:'Practice bookings',rows:BOOKS.filter(b=>b.room===r.name).map(b=>[DAYS[b.day]+' '+dayDate(b.w,b.day).getDate()+' · '+hh(b.hour),b.who+' · '+b.why])},{h:'Classes this week',rows:sessionsOf(0).filter(s=>s.room===r.name).map(s=>[DAYS[s.day]+' '+hh(s.hour),s.cls.name])},{h:'Room',rows:[['Holds',r.cap+' people'],['Has',r.equip]]}].filter(g=>g.rows.length),
  actions:[[r.book?'Stop practice bookings':'Allow practice bookings',r.book?'calendar-x':'calendar-check',1],['Book this room','calendar-plus']]})};
SUB2COLL.rooms='rooms';
const freeRoomAt=(w,day,hour,room)=>!sessionsOf(w).some(s=>s.room===room&&s.day===day&&s.hour===hour&&!s.cancelled)&&!BOOKS.some(b=>b.room===room&&b.w===w&&b.day===day&&b.hour===hour);
function bookRoom(room,who){const rooms=ROOMS.filter(r=>r.book).map(r=>r.name);Modal.open({title:'Book a practice room',sub:'An hour at a time. Only rooms free of classes are offered.',fields:[{id:'r',l:'Room',type:'select',req:1,half:1,v:room||rooms[0],opts:rooms},{id:'d',l:'Day',type:'select',req:1,half:1,v:'5',opts:[['2','Wed 9 Dec'],['5','Sat 12 Dec'],['6','Sun 13 Dec']]},{id:'h',l:'Time',type:'select',req:1,half:1,v:'13',opts:[9,10,11,12,13,14,15,16,17].map(h=>[String(h),hh(h)])},{id:'who',l:'For',type:'select',req:1,half:1,v:who||'Tolu Adebayo',opts:onlyKids().concat(D.staff.filter(t=>t.kind==='Teacher').map(t=>t.name))}],
 submit:'Book it',onSave:v=>{if(!freeRoomAt(1,+v.d,+v.h,v.r))return toast(v.r+' is taken then. Try another hour.');BOOKS.push({id:'b'+Date.now(),room:v.r,w:1,day:+v.d,hour:+v.h,who:v.who,why:'Practice'});keepScroll(render);toast(v.r+' booked · '+DAYS[+v.d]+' '+hh(+v.h))}})}
PACT.rooms={'Book this room':r=>bookRoom(r.name),'Allow practice bookings':r=>{r.book=true;render();toast(r.name+' can be booked for practice')},'Stop practice bookings':r=>{r.book=false;render();toast(r.name+' is for classes only now')}};
document.addEventListener('click',e=>{if(!e.target.closest('[data-rmbook]'))return;e.preventDefault();e.stopPropagation();bookRoom()},true);

/* ── Exams ── */
const EXAMS=[
 {id:'ex1',stu:'Zainab Hassan',board:'ABRSM',subj:'Piano',grade:3,teacher:'Mrs Adaeze Nnaji',st:'approved',fee:52000,acc:false,fam:'f1'},
 {id:'ex2',stu:'Tolu Adebayo',board:'ABRSM',subj:'Guitar',grade:2,teacher:'Mr Femi Ojo',st:'awaiting',fee:46000,acc:false,fam:'f2'},
 {id:'ex3',stu:'Ngozi Eze',board:'ABRSM',subj:'Piano',grade:1,teacher:'Mrs Adaeze Nnaji',st:'proposed',fee:42000,acc:false,fam:'f4'},
 {id:'ex4',stu:'Tobi Bakare',board:'ABRSM',subj:'Violin',grade:3,teacher:'Mr Tunde Bello',st:'awaiting',fee:52000,acc:true,accBy:'',fam:'f5'},
 {id:'ex5',stu:'Kemi Adebayo',board:'Trinity',subj:'Singing',grade:4,teacher:'Ms Ruth Alabi',st:'entered',fee:58000,acc:true,accBy:'Mrs Adaeze Nnaji',fam:'f2'},
 {id:'ex6',stu:'Chidi Okonkwo',board:'ABRSM',subj:'Theory',grade:3,teacher:'Mrs Adaeze Nnaji',st:'result',fee:30000,acc:false,res:'Merit',mark:'84/100',fam:'f3'}];
const EX_ST={proposed:['','Proposed by teacher'],awaiting:['wait','Waiting for family'],approved:['ok','Family approved'],entered:['ok','Entered'],result:['ok','Result in']};
const EX_SESSION='TONI 2027 · practical exams 6–20 March · entries close Sat 16 Jan';
COLL.exams={area:'Progress',title:'Exams',search:'Search students, boards…',rows:()=>EXAMS,
 actions:'<button class="u-btn s sm" data-exsubmit>'+ic('send')+'Send approved entries</button><button class="u-btn sm" data-exnew>'+ic('plus')+'Propose an entry</button>',
 stats:()=>[['Entries',String(EXAMS.filter(x=>x.st!=='result').length),EX_SESSION.split(' · ')[0],''],['Waiting for families',String(EXAMS.filter(x=>x.st==='awaiting').length),'Entries close Sat 16 Jan',EXAMS.some(x=>x.st==='awaiting')?'bad':''],['Need an accompanist',String(EXAMS.filter(x=>x.acc&&!x.accBy).length),EXAMS.some(x=>x.acc&&!x.accBy)?'Not booked yet':'All booked',EXAMS.some(x=>x.acc&&!x.accBy)?'bad':'']],
 tabs:[['all','All','graduation-cap',()=>true],['todo','To do','circle-alert',x=>['proposed','awaiting'].includes(x.st)||(x.acc&&!x.accBy)],['entered','Entered','send',x=>['approved','entered'].includes(x.st)],['results','Results','award',x=>x.st==='result']],
 chips:[['board','Board',x=>x.board],['subj','Subject',x=>x.subj]],sorts:[['st','By stage',(a,b)=>Object.keys(EX_ST).indexOf(a.st)-Object.keys(EX_ST).indexOf(b.st)],['name','A–Z',(a,b)=>a.stu.localeCompare(b.stu)]],
 text:x=>x.stu+' '+x.board+' '+x.subj+' '+x.teacher,
 cols:[['Student',x=>avt(x.stu)],['Exam',x=>'<b>'+esc(x.board+' '+x.subj+' · Grade '+x.grade)+'</b><span class="kind">'+esc(x.teacher)+'</span>'],['Stage',x=>dot(...EX_ST[x.st])],['Accompanist',x=>x.acc?(x.accBy?esc(x.accBy):'<span class="age bad">Not booked</span>'):'<span class="age">Not needed</span>'],['Fee',x=>x.st==='result'?'<b>'+esc(x.res)+'</b>':'<span class="mono">'+naira(x.fee)+'</span>','r']],
 panel:x=>null};
/* panel needs accompanist action too */
const exPanel0=x=>{const p={title:x.stu,sub:x.board+' '+x.subj+' · Grade '+x.grade,pills:[dot(...EX_ST[x.st])],
 notes:[x.st==='awaiting'?['','The family has been asked to approve the entry and the '+naira(x.fee)+' fee in their portal. Entries close Sat 16 Jan.']:null,x.acc&&!x.accBy?['bad','This exam needs an accompanist and none is booked.']:null].filter(Boolean),
 groups:[{h:'Entry',rows:[['Board',x.board],['Subject',x.subj+' · Grade '+x.grade],['Session','TONI 2027 · 6–20 March'],['Teacher',x.teacher],['Fee',naira(x.fee)+(['awaiting','proposed'].includes(x.st)?' · invoiced once approved':' · invoiced separately')],['Accompanist',x.acc?(x.accBy||'Not booked'):'Not needed']]},x.st==='result'?{h:'Result',rows:[['Result',x.res],['Mark',x.mark]]}:null].filter(Boolean),
 actions:x.st==='proposed'?[['Ask the family','send',1],['Decline','x',0,'d']]:x.st==='awaiting'?[['Remind the family','bell',1],['Approved by phone','phone']]:x.st==='approved'?[['Mark entered','send',1]]:x.st==='entered'?[['Record the result','award',1]]:[['Share the certificate','share-2',1]]};
 if(x.acc&&!x.accBy&&x.st!=='result')p.actions.splice(1,0,['Book an accompanist','user-plus']);return p};
COLL.exams.panel=exPanel0;SUB2COLL.exams='exams';
PACT.exams={
 'Ask the family':x=>{x.st='awaiting';render();toast('Sent to '+x.stu.split(' ')[0]+'’s family to approve, with the fee')},
 'Remind the family':x=>toast('Reminder sent · entries close Sat 16 Jan'),
 'Approved by phone':x=>Modal.open({title:'Approved by phone',intro:'Record who agreed and when. They’ll get a written confirmation to keep.',fields:[{id:'w',l:'Who agreed',req:1,v:(famById(x.fam)||{}).guardian||''}],submit:'Record',onSave:()=>{x.st='approved';render();toast('Approved · '+naira(x.fee)+' invoiced as its own line')}}),
 'Decline':x=>{const k=EXAMS.indexOf(x);EXAMS.splice(k,1);cs('exams').sel=null;render();toast('Entry removed',()=>{EXAMS.splice(k,0,x);render()})},
 'Mark entered':x=>{x.st='entered';render();toast('Marked entered with '+x.board)},
 'Book an accompanist':x=>Modal.open({title:'Accompanist for '+x.stu,sub:x.board+' '+x.subj+' · Grade '+x.grade,fields:[{id:'a',l:'Accompanist',type:'select',req:1,opts:['Mrs Adaeze Nnaji','External · Mr Kunle Ade (₦15,000)']},{id:'r',l:'Rehearsal',type:'select',v:'1',opts:[['1','One rehearsal the week before'],['2','Two rehearsals']]}],submit:'Book',onSave:v=>{x.accBy=v.a.split(' (')[0];render();toast('Accompanist booked · rehearsal added to both calendars')}}),
 'Record the result':x=>Modal.open({title:'Result for '+x.stu,fields:[{id:'r',l:'Result',type:'select',req:1,opts:['Distinction','Merit','Pass','Below pass']},{id:'m',l:'Mark',half:1,ph:'e.g. 128/150'}],submit:'Save',onSave:v=>{Object.assign(x,{st:'result',res:v.r,mark:v.m||'—'});render();toast('Saved · the family and teacher can see it now')}}),
 'Share the certificate':x=>toast('Shared to '+x.stu.split(' ')[0]+'’s family portal')};
document.addEventListener('click',e=>{const n=e.target.closest('[data-exnew]'),s=e.target.closest('[data-exsubmit]');if(!n&&!s)return;e.preventDefault();e.stopPropagation();
 if(s){const L=EXAMS.filter(x=>x.st==='approved');if(!L.length)return toast('No approved entries waiting to send');L.forEach(x=>x.st='entered');render();return toast(pl(L.length,'entry','entries')+' sent to the board · fees invoiced')}
 Modal.open({title:'Propose an exam entry',sub:EX_SESSION,fields:[{id:'s',l:'Student',type:'select',req:1,opts:onlyKids()},{id:'b',l:'Board',type:'select',req:1,half:1,opts:['ABRSM','Trinity']},{id:'g',l:'Grade',type:'select',req:1,half:1,opts:['1','2','3','4','5','6','7','8']},{id:'j',l:'Subject',type:'select',req:1,half:1,opts:['Piano','Violin','Guitar','Singing','Drums','Theory']},{id:'a',l:'Needs an accompanist',type:'select',half:1,v:'no',opts:[['no','No'],['yes','Yes']]}],submit:'Propose',
  onSave:v=>{const st=STU.find(x=>x.name===v.s);EXAMS.push({id:'ex'+Date.now(),stu:v.s,board:v.b,subj:v.j,grade:+v.g,teacher:st?st.teacher:'',st:'proposed',fee:30000+(+v.g)*6000,acc:v.a==='yes',accBy:'',fam:st?st.fam:''});render();toast('Proposed · ask the family when you’re ready')}})},true);

/* ── Expenses ── */
const EXP=[{id:'e1',at:D.d(-2),what:'Piano tuning · Room 2 grand',cat:'Instruments',amt:35000,by:'Funmi Adeyemi',rec:true,st:'approved'},{id:'e2',at:D.d(-4),what:'Diesel · generator, two weeks',cat:'Running costs',amt:88000,by:'Kemi Okoro',rec:true,st:'waiting'},{id:'e3',at:D.d(-6),what:'Violin bridge repair',cat:'Instruments',amt:18000,by:'Mr Tunde Bello',rec:false,st:'approved'},{id:'e4',at:D.d(-9),what:'Showcase programmes · printing',cat:'Events',amt:42000,by:'Funmi Adeyemi',rec:true,st:'approved'},{id:'e5',at:D.d(-12),what:'Internet · December',cat:'Running costs',amt:25000,by:'Funmi Adeyemi',rec:true,st:'approved'},{id:'e6',at:D.d(-1),what:'Snacks · Saturday volunteers',cat:'Staff',amt:12500,by:'Kemi Okoro',rec:false,st:'approved'}];
const EXP_LIMIT=50000;
COLL.expenses={area:'Money',title:'Expenses',search:'Search expenses…',rows:()=>EXP,
 actions:'<button class="u-btn sm" data-xpnew>'+ic('plus')+'Add an expense</button>',
 stats:()=>{const m=EXP.reduce((n,x)=>n+x.amt,0),inc=430000;return [['Spent this month',naira(m),pl(EXP.length,'expense'),''],['Kept after costs',naira(inc-m),'Collected '+naira(inc)+' this term so far',''],['Missing receipts',String(EXP.filter(x=>!x.rec).length),EXP.some(x=>!x.rec)?'Ask for a photo':'All in',EXP.some(x=>!x.rec)?'bad':'']]},
 tabs:[['all','All','receipt',()=>true],['wait','Needs a second admin','users',x=>x.st==='waiting'],['norec','No receipt','file-x',x=>!x.rec]],
 chips:[['cat','Category',x=>x.cat]],sorts:[['new','Newest first',(a,b)=>b.at-a.at],['amt','Largest first',(a,b)=>b.amt-a.amt]],
 text:x=>x.what+' '+x.cat+' '+x.by,
 cols:[['Expense',x=>'<b>'+esc(x.what)+'</b><span class="kind">'+esc(x.cat)+'</span>'],['When',x=>D.fd(x.at)],['By',x=>avt(x.by),'opt'],['Receipt',x=>x.rec?dot('ok','Attached'):dot('bad','Missing')],['Status',x=>x.st==='waiting'?dot('wait','Second admin'):dot('ok','Approved')],['Amount',x=>'<span class="mono">'+naira(x.amt)+'</span>','r']],
 panel:x=>({title:x.what,sub:x.cat+' · '+D.fd(x.at),pills:[x.st==='waiting'?dot('wait','Needs a second admin'):dot('ok','Approved')],notes:[x.st==='waiting'?['','Over '+naira(EXP_LIMIT)+', so a second admin approves it. '+x.by+' can’t approve their own.']:null,!x.rec?['bad','No receipt yet.']:null].filter(Boolean),
  groups:[{h:'Expense',rows:[['Amount',naira(x.amt)],['Category',x.cat],['Paid by',x.by],['Receipt',x.rec?'Attached':'Missing']]}],
  actions:[x.st==='waiting'?['Approve','check',1]:null,!x.rec?['Ask for the receipt','camera',x.st!=='waiting'?1:0]:null,['Delete','trash-2',0,'d']].filter(Boolean)})};
SUB2COLL.expenses='expenses';
PACT.expenses={'Approve':x=>{x.st='approved';render();toast('Approved by you · second admin')},'Ask for the receipt':x=>toast('Asked '+x.by.split(' ')[0]+' for a photo of the receipt'),'Delete':x=>{const k=EXP.indexOf(x);EXP.splice(k,1);cs('expenses').sel=null;render();toast('Deleted',()=>{EXP.splice(k,0,x);render()})}};
document.addEventListener('click',e=>{if(!e.target.closest('[data-xpnew]'))return;e.preventDefault();e.stopPropagation();Modal.open({title:'Add an expense',fields:[{id:'w',l:'What for',req:1},{id:'a',l:'Amount (₦)',req:1,half:1,check:v=>/^\d[\d,]*$/.test(v.trim())?'':'Numbers only'},{id:'c',l:'Category',type:'select',req:1,half:1,opts:['Instruments','Running costs','Events','Staff','Marketing','Other']},{id:'r',l:'Receipt',type:'select',v:'yes',opts:[['yes','I have a photo'],['no','I’ll add it later']]}],submit:'Add',
 onSave:v=>{const amt=+v.a.replace(/,/g,'');EXP.unshift({id:'e'+Date.now(),at:new Date(NOW),what:v.w,cat:v.c,amt,by:'Funmi Adeyemi',rec:v.r==='yes',st:amt>EXP_LIMIT?'waiting':'approved'});render();toast(amt>EXP_LIMIT?'Added · over '+naira(EXP_LIMIT)+', so a second admin approves it':'Added')}})},true);

/* ── sidebar counts and Ask ── */
SEC_N.resources=()=>INSTR.filter(inLate).length;
const secProg=SEC_N.progress;SEC_N.progress=()=>secProg()+EXAMS.filter(x=>x.st==='awaiting'||(x.acc&&!x.accBy)).length;
ASKS.push([/instrument|loan|violin back|keyboard/i,'Which instruments are overdue?',()=>({t:INSTR.filter(inLate).map(i=>i.name+' · '+i.who+' · due '+D.fd(i.due)).join('\n')||'None. Every loan is on time.',src:'Instruments',go:'instruments'})]);
ASKS.push([/exam|abrsm|trinity|grade/i,'Which exam entries need me?',()=>({t:EXAMS.filter(x=>x.st==='awaiting'||x.st==='proposed'||(x.acc&&!x.accBy)).map(x=>x.stu+' · '+x.board+' '+x.subj+' '+x.grade+' · '+(x.acc&&!x.accBy?'needs an accompanist':EX_ST[x.st][1].toLowerCase())).join('\n')||'Nothing. Entries are on track.',src:'Exams',go:'exams'})]);

/* ── portals ── */
/* family: approve exam entries; see loans and return dates */
const famNeedsG=famNeeds;famNeeds=function(){const n=famNeedsG(),fam=(PFAM&&PFAM.id)||'f2';
 EXAMS.filter(x=>x.fam===fam&&x.st==='awaiting').forEach(x=>n.unshift({i:'graduation-cap',t:'Approve '+x.stu.split(' ')[0]+'’s '+x.board+' '+x.subj+' Grade '+x.grade,s:naira(x.fee)+' · entries close Sat 16 Jan',a:'Review',go:()=>Modal.open({title:x.board+' '+x.subj+' · Grade '+x.grade,sub:'For '+x.stu+' · recommended by '+x.teacher,intro:'Practical exams run 6–20 March. The exact day comes from the board about four weeks before. The fee is invoiced on its own and is separate from tuition.',fields:[{id:'d',l:'Your answer',type:'select',req:1,v:'yes',opts:[['yes','Yes, enter '+x.stu.split(' ')[0]+' · '+naira(x.fee)],['later','Not this time']]}],submit:'Send',onSave:v=>{x.st=v.d==='yes'?'approved':'proposed';keepScroll(render);toast(v.d==='yes'?'Approved · '+x.teacher.split(' ').pop()+' has been told':'Thanks · '+x.teacher.split(' ').pop()+' will suggest another session')}})}));
 INSTR.filter(i=>i.st==='out'&&PKIDS.some(k=>k.name===i.who)).forEach(i=>{const days=Math.ceil((i.due-NOW)/864e5);if(days<=14)n.push({i:'guitar',t:'Bring back the '+i.name.split(' ·')[0],s:days<0?'It was due '+D.fd(i.due)+'. Reply if you need longer.':'Due '+D.fd(i.due)+' · or ask to keep it longer',a:'Keep longer',go:()=>{i.due=new Date(i.due.getTime()+28*864e5);keepScroll(render);toast('Kept until '+D.fd(i.due))}})});
 return n};
/* student: book a practice room from Practice; see the exam ahead on Progress */
const sPracticeG=sPractice;sPractice=function(){sPracticeG();const side=document.querySelector('.ps-side');if(!side)return;const mine=BOOKS.filter(b=>b.who===ME_S.name);
 side.insertAdjacentHTML('afterbegin','<section class="ps-card"><h3>Practise at the centre</h3>'+(mine.length?'<ul class="g2-l pl">'+mine.map(b=>'<li>'+ic('door-open')+'<span><b>'+esc(b.room)+' · '+DAYS[b.day]+' '+hh(b.hour)+'</b><small>'+esc(ROOMS.find(r=>r.name===b.room).equip)+'</small></span></li>').join('')+'</ul>':'<p class="ps-tip">Book a free room for an hour before or after class.</p>')+'<button class="u-btn s sm ps-mb" data-lbook>'+ic('calendar-plus')+'Book a practice room</button></section>');if(window.lucide)lucide.createIcons({attrs:{class:'ac-ico'}})};
document.addEventListener('click',e=>{if(!e.target.closest('[data-lbook]'))return;e.preventDefault();e.stopPropagation();bookRoom(null,ME_S.name)},true);
const sProgressG=sProgress;sProgress=function(){sProgressG();const ex=EXAMS.find(x=>x.stu===ME_S.name&&x.st!=='result'),g=document.querySelector('.pgrid');if(!ex||!g)return;
 g.insertAdjacentHTML('afterbegin',card(ex.board+' '+ex.subj+' · Grade '+ex.grade,'<div class="pkid"><p class="pbody">'+(ex.st==='awaiting'?'Your teacher thinks you’re ready. Your family is deciding.':ex.st==='proposed'?'Your teacher is thinking about entering you.':'You’re entered for March.')+'</p><ul class="g2-l pl"><li>'+ic('music')+'<span><b>Three pieces</b><small>Romanza and two more from the list</small></span></li><li>'+ic('list-music')+'<span><b>Scales and arpeggios</b><small>Grade '+ex.grade+' list · from memory</small></span></li><li>'+ic('eye')+'<span><b>Sight-reading</b><small>A short piece you haven’t seen</small></span></li><li>'+ic('ear')+'<span><b>Aural tests</b><small>Clapping, singing back, spotting changes</small></span></li></ul></div>'));if(window.lucide)lucide.createIcons({attrs:{class:'ac-ico'}})};
/* teacher: propose an exam entry from a student's page */
PNAV.teach.forEach(g=>{if(g[0]==='Teaching'){g[1].push(['exams','Exams','graduation-cap'])}});
const renderEX=_render;_render=function(){const [a,b]=location.hash.slice(1).split('/');if(a==='teach'&&b==='exams'){const mine=EXAMS.filter(x=>x.teacher===ME_T.name);
 return shell('exams',['Exams'],'<div class="pg">'+head('Exams','<button class="u-btn sm" data-exnew>'+ic('plus')+'Propose an entry</button>')+'<p class="pintro">'+esc(EX_SESSION)+'. You propose; the family approves the entry and the fee; the office enters it with the board.</p><section class="card"><ul class="g2-l pl">'+(mine.length?mine.map(x=>'<li>'+ic('graduation-cap')+'<span><b>'+esc(x.stu)+' · '+esc(x.board+' '+x.subj+' Grade '+x.grade)+'</b><small>'+esc(EX_ST[x.st][1])+(x.acc?' · accompanist: '+(x.accBy||'not booked'):'')+(x.res?' · '+x.res:'')+'</small></span></li>').join(''):'<li>'+ic('info')+'<span><b>No entries yet</b></span></li>')+'</ul></section></div>')}
 return renderEX()};
