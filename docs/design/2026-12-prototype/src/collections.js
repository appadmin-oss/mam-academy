/* ── Collections: one page engine for every list in the console (Applications, Students, Families, Staff, Classes,
   Invoices). Same anatomy as Inbox: title + actions, underline tabs with counts, toolbar (search, filter chips, sort),
   a table in a bordered card, and the side panel with grey group cards and a pinned decision bar. ── */
const D=(()=>{
 const d=(n,h=10)=>{const t=new Date(NOW);t.setDate(t.getDate()+n);t.setHours(h,0,0,0);return t};
 const fd=t=>t.toLocaleDateString('en-GB',{weekday:'short',day:'numeric',month:'short'});
 const ft=t=>t.toLocaleTimeString('en-GB',{hour:'2-digit',minute:'2-digit'});
 const apps=[
  ['a1','Amara Okafor',9,'Piano','new',null,'Chioma Okafor',-1,false,'Self-taught on a keyboard at home; mother asks about Saturday mornings.'],
  ['a2','Tobi Lawal',12,'Violin','new',null,'Kemi Lawal',-2,true,'Grade 3 with a private teacher. Family asks about a bursary.'],
  ['a3','Daniel Nwosu',7,'Drums','audition',d(1,10),'Peter Nwosu',-4,false,'Very keen; school band since September.'],
  ['a4','Ife Adeyemi',14,'Voice','audition',d(2,11),'Bisi Adeyemi',-5,false,'Church choir soloist. Wants exam preparation.'],
  ['a5','Musa Bello',10,'Guitar','audition',d(1,12),'Hauwa Bello',-6,true,'Sibling of a current student (Aisha Bello, Guitar 2).'],
  ['a6','Grace Etim',11,'Piano','offered',null,'Mary Etim',-9,false,'Strong audition. Offer sent 3 days ago, no reply yet.'],
  ['a7','Samuel Obi',8,'Violin','offered',null,'Ngozi Obi',-12,false,'Offer sent; family asked to start in January.'],
  ['a8','Zara Ahmed',13,'Piano','accepted',null,'Fatima Ahmed',-15,false,'Accepted. Starts Saturday Piano 3.'],
  ['a9','Kelechi Uba',9,'Drums','accepted',null,'Ada Uba',-18,true,'Accepted with a 50% bursary.'],
  ['a10','Bola Shittu',15,'Guitar','declined',null,'Rasheed Shittu',-20,false,'Declined: timetable clash with school.'],
 ].map(r=>({id:r[0],name:r[1],age:r[2],inst:r[3],stage:r[4],slot:r[5],guardian:r[6],applied:d(r[7]),bursary:r[8],note:r[9]}));
 const classes=[
  ['k1','Piano 1','Mrs Adaeze Nnaji','Sat',9,'Room 2',8,10,94],['k2','Piano 3','Mrs Adaeze Nnaji','Sat',11,'Room 2',9,10,91],
  ['k3','Violin 2','Mr Tunde Bello','Sat',10,'Hall',11,12,88],['k4','Guitar 2','Mr Femi Ojo','Sat',12,'Room 4',12,12,90],
  ['k5','Drums 1','Mr Segun Ade','Sat',14,'Studio',6,8,85],['k6','Voice ensemble','Ms Ruth Alabi','Sun',15,'Hall',14,20,93],
  ['k7','Theory Grade 3','Mrs Adaeze Nnaji','Wed',17,'Online',7,15,79],
 ].map(r=>({id:r[0],name:r[1],teacher:r[2],day:r[3],hour:r[4],room:r[5],n:r[6],cap:r[7],att:r[8]}));
 const fams=[['f1','Hassan','Ibrahim Hassan','08031234567',['Zainab'],92500,'Lagos main'],['f2','Adebayo','Folake Adebayo','08029876543',['Tolu','Kemi'],0,'Lagos main'],
  ['f3','Okonkwo','Grace Okonkwo','08051112233',['Chidi'],185000,'Lekki studio'],['f4','Eze','Chioma Eze','08067778899',['Ngozi'],0,'Lagos main'],
  ['f5','Bakare','Kunle Bakare','08094445566',['Femi','Tobi'],46000,'Lagos main'],['f6','Ajayi','Sola Ajayi','08012223344',['Bimpe'],0,'Abuja'],
  ['f7','Ahmed','Fatima Ahmed','08075556677',['Zara'],0,'Lagos main'],['f8','Uba','Ada Uba','08038889900',['Kelechi'],23000,'Lekki studio']]
  .map(r=>({id:r[0],name:r[1]+' family',sur:r[1],guardian:r[2],phone:r[3],kids:r[4],owed:r[5],centre:r[6]}));
 const kc={Zainab:['k2'],Tolu:['k4'],Kemi:['k6'],Chidi:['k3','k7'],Ngozi:['k1'],Femi:['k5'],Tobi:['k3'],Bimpe:['k6'],Zara:['k2'],Kelechi:['k5']};
 const att={Zainab:96,Tolu:88,Kemi:91,Chidi:72,Ngozi:94,Femi:83,Tobi:90,Bimpe:97,Zara:100,Kelechi:86};
 const students=fams.flatMap(f=>f.kids.map((k,j)=>({id:'s'+f.id+j,name:k+' '+f.sur,first:k,fam:f.id,classes:kc[k]||[],att:att[k]||90,owed:j===0?f.owed:0,status:att[k]<75?'watch':'active'})));
 const staff=[['t1','Mrs Adaeze Nnaji','Piano · Theory','Teacher',true,'2027-03'],['t2','Mr Tunde Bello','Violin','Teacher',true,'2027-08'],['t3','Mr Femi Ojo','Guitar','Teacher',true,'2026-12'],
  ['t4','Mr Segun Ade','Drums','Teacher',false,null],['t5','Ms Ruth Alabi','Voice','Teacher',true,'2027-05'],['t6','Ngozi Obi','Safeguarding lead','Admin',true,'2027-01'],['t7','Aisha Musa','Admissions','Admin',true,'2027-09']]
  .map(r=>({id:r[0],name:r[1],role:r[2],kind:r[3],vetted:r[4],expires:r[5]}));
 const inv=[['INV-2043','f1',92500,-75,'overdue'],['INV-2051','f3',185000,-62,'overdue'],['INV-2060','f5',46000,-12,'overdue'],['INV-2071','f8',23000,4,'due'],
  ['INV-2072','f2',120000,-20,'paid'],['INV-2073','f4',95000,-18,'paid'],['INV-2074','f6',95000,-16,'paid'],['INV-2075','f7',120000,-10,'paid'],['INV-2080','f1',92500,10,'draft']]
  .map(r=>({id:r[0],fam:r[1],amount:r[2],due:d(r[3]),status:r[4]}));
 return {apps,classes,fams,students,staff,inv,fd,ft,d};
})();
const famById=id=>D.fams.find(f=>f.id===id);
const clsById=id=>D.classes.find(c=>c.id===id);
const C={};   // per-page state: {tab,q,sel,f:{},sort}
const cs=p=>C[p]||(C[p]={tab:null,q:'',sel:null,f:{},sort:null});
const dot=(tone,label)=>'<span class="sd '+tone+'"><i></i>'+esc(label)+'</span>';
const avt=(n,sub)=>'<span class="who2"><span class="u-av mav">'+ini(n)+'</span><span><b>'+esc(n)+'</b>'+(sub?'<small>'+esc(sub)+'</small>':'')+'</span></span>';
const mon=s=>s?new Date(s+'-01').toLocaleDateString('en-GB',{month:'short',year:'numeric'}):'';
const daysAgo=t=>{const n=Math.round((NOW-t)/864e5);return n<=0?'today':n===1?'1 day':n+' days'};

const COLL={
 applications:{area:'Admissions',title:'Applications',search:'Search applicants, guardians…',rows:()=>D.apps,
  actions:'<a class="lk" href="#auditions">'+'<i data-lucide="calendar-clock"></i>Audition slots</a><button class="u-btn sm"><i data-lucide="plus"></i>Add applicant</button>',
  tabs:[['all','All','inbox',()=>true],['new','New','sparkle',r=>r.stage==='new'],['audition','Auditions','calendar-clock',r=>r.stage==='audition'],['offered','Offered','send',r=>r.stage==='offered'],['accepted','Accepted','circle-check',r=>r.stage==='accepted'],['declined','Declined','circle-x',r=>r.stage==='declined']],
  chips:[['inst','Instrument',r=>r.inst],['bursary','Bursary',r=>r.bursary?'Asked for a bursary':'No bursary']],
  sorts:[['new','Newest first',(a,b)=>b.applied-a.applied],['old','Waiting longest',(a,b)=>a.applied-b.applied],['name','Name A–Z',(a,b)=>a.name.localeCompare(b.name)]],
  text:r=>r.name+' '+r.guardian+' '+r.inst,
  cols:[['Applicant',r=>avt(r.name,'Age '+r.age+' · '+r.guardian)],['Instrument',r=>'<span class="kind"><i data-lucide="music"></i>'+r.inst+'</span>','opt'],
   ['Stage',r=>dot(...({new:['new','New'],audition:['wait','Audition'],offered:['wait','Offer sent'],accepted:['ok','Accepted'],declined:['','Declined']})[r.stage])],
   ['Next step',r=>r.stage==='audition'?'<span class="mono">'+D.fd(r.slot)+' · '+D.ft(r.slot)+'</span>':r.stage==='new'?'Book an audition':r.stage==='offered'?'Waiting on the family':r.stage==='accepted'?'Enrol in a class':'—','opt'],
   ['Applied',r=>'<span class="age">'+daysAgo(r.applied)+'</span>','r']],
  panel:r=>({title:r.name,sub:'Age '+r.age+' · '+r.inst+' · applied '+daysAgo(r.applied)+(daysAgo(r.applied)==='today'?'':' ago'),
   pills:[dot(...({new:['new','New'],audition:['wait','Audition booked'],offered:['wait','Offer sent'],accepted:['ok','Accepted'],declined:['','Declined']})[r.stage]),r.bursary?'<span class="pill"><i data-lucide="heart-handshake"></i>Bursary requested</span>':''],
   note:r.stage==='offered'&&(NOW-r.applied)>7*864e5?['wait','No reply to the offer for '+daysAgo(new Date(+r.applied+3*864e5))+'. A reminder usually gets an answer.']:null,
   groups:[['Applicant',[['Instrument',r.inst],['Age',r.age+''],['Notes',r.note]]],['Guardian',[['Name',r.guardian],['Contact','Email and WhatsApp on file']]],
    ...(r.stage==='audition'?[['Audition',[['When',D.fd(r.slot)+' · '+D.ft(r.slot)],['Panel','Mrs Adaeze Nnaji, Mr Tunde Bello'],['Room','Hall']]]]:[])],
   actions:({new:[['Book an audition','calendar-plus',1],['Decline','circle-x',0,'d']],audition:[['Record result','clipboard-check',1],['Move the slot','calendar-clock']],offered:[['Send a reminder','bell',1],['Withdraw offer','circle-x',0,'d']],accepted:[['Enrol in a class','user-plus',1]],declined:[['Reopen','rotate-ccw',1]]})[r.stage]})},
 members:{area:'People',title:'Students',search:'Search students, families, classes…',rows:()=>D.students,
  actions:'<a class="lk" href="#"><i data-lucide="download"></i>Export</a><button class="u-btn sm"><i data-lucide="plus"></i>Add student</button>',
  tabs:[['all','All','users',()=>true],['watch','Needs attention','triangle-alert',r=>r.status==='watch'||r.owed>0],['owing','Owing','wallet',r=>r.owed>0]],
  chips:[['class','Class',r=>r.classes.map(c=>clsById(c).name)],['centre','Centre',r=>famById(r.fam).centre]],
  sorts:[['name','Name A–Z',(a,b)=>a.name.localeCompare(b.name)],['att','Lowest attendance',(a,b)=>a.att-b.att],['owed','Most owed',(a,b)=>b.owed-a.owed]],
  text:r=>r.name+' '+famById(r.fam).guardian+' '+r.classes.map(c=>clsById(c).name).join(' '),
  cols:[['Student',r=>avt(r.name,famById(r.fam).name)],['Classes',r=>r.classes.map(c=>'<span class="kind">'+clsById(c).name+'</span>').join(' '),'opt'],
   ['Attendance',r=>'<span class="meter"><i style="width:'+r.att+'%" class="'+(r.att<75?'bad':'')+'"></i></span><span class="age'+(r.att<75?' bad':'')+'">'+r.att+'%</span>'],
   ['Balance',r=>r.owed?'<span class="age bad">'+naira(r.owed)+'</span>':'<span class="age muted">Paid up</span>','r']],
  panel:r=>{const f=famById(r.fam);return {title:r.name,sub:f.name+' · '+f.centre,
   pills:[dot(r.status==='watch'?'bad':'ok',r.status==='watch'?'Attendance falling':'Active'),r.owed?'<span class="pill"><i data-lucide="wallet"></i>'+naira(r.owed)+' owed</span>':''],
   note:r.status==='watch'?['wait','Missed 3 of the last 5 classes. A call to the family usually helps before it becomes a drop-out.']:null,
   groups:[['Classes',r.classes.map(c=>{const k=clsById(c);return [k.name,k.day+' '+String(k.hour).padStart(2,'0')+':00 · '+k.teacher]})],['Family',[['Guardian',f.guardian],['Phone',f.phone],['Siblings',f.kids.filter(k=>k!==r.first).join(', ')||'None']]],['This term',[['Attendance',r.att+'%'],['Balance',r.owed?naira(r.owed)+' overdue':'Paid up']]]],
   actions:[['Message the family','message-circle',1],['Move class','arrow-left-right'],...(r.owed?[['Send a reminder','bell']]:[])]}}},
 families:{area:'People',title:'Families',search:'Search families, guardians, phone numbers…',rows:()=>D.fams,
  actions:'<button class="u-btn sm"><i data-lucide="plus"></i>Add family</button>',
  tabs:[['all','All','home',()=>true],['owing','Owing','wallet',r=>r.owed>0]],
  chips:[['centre','Centre',r=>r.centre]],
  sorts:[['name','Name A–Z',(a,b)=>a.name.localeCompare(b.name)],['owed','Most owed',(a,b)=>b.owed-a.owed]],
  text:r=>r.name+' '+r.guardian+' '+r.phone+' '+r.kids.join(' '),
  cols:[['Family',r=>avt(r.name,r.guardian)],['Children',r=>r.kids.join(', ')],['Centre',r=>r.centre,'opt'],['Balance',r=>r.owed?'<span class="age bad">'+naira(r.owed)+'</span>':'<span class="age muted">Paid up</span>','r']],
  panel:r=>({title:r.name,sub:r.guardian+' · '+r.centre,pills:[r.owed?dot('bad',naira(r.owed)+' owed'):dot('ok','Paid up')],
   groups:[['Guardian',[['Name',r.guardian],['Phone',r.phone],['Prefers','WhatsApp']]],['Children',r.kids.map(k=>{const s=D.students.find(x=>x.first===k&&x.fam===r.id);return [k,s.classes.map(c=>clsById(c).name).join(', ')+' · '+s.att+'% attendance']})]],
   actions:[['Message','message-circle',1],['New invoice','receipt'],['Add a child','user-plus']]})},
 staff:{area:'People',title:'Staff',search:'Search staff…',rows:()=>D.staff,
  actions:'<button class="u-btn sm"><i data-lucide="plus"></i>Invite staff</button>',
  tabs:[['all','All','users',()=>true],['teachers','Teachers','music',r=>r.kind==='Teacher'],['admins','Admins','key-round',r=>r.kind==='Admin'],['vetting','Vetting due','shield-alert',r=>!r.vetted||(r.expires&&r.expires<='2027-01')]],
  chips:[],sorts:[['name','Name A–Z',(a,b)=>a.name.localeCompare(b.name)]],text:r=>r.name+' '+r.role,
  cols:[['Name',r=>avt(r.name,r.role)],['Role',r=>r.kind,'opt'],['Vetting',r=>!r.vetted?dot('bad','Not vetted'):r.expires<='2027-01'?dot('wait','Renew by '+mon(r.expires)):dot('ok','Valid to '+mon(r.expires))],['Classes',r=>String(D.classes.filter(c=>c.teacher===r.name).length),'r']],
  panel:r=>({title:r.name,sub:r.role+' · '+r.kind,pills:[!r.vetted?dot('bad','Not vetted'):dot('ok','Vetted')],
   note:!r.vetted?['bad','Can’t be left alone with students until vetting is complete.']:null,
   groups:[['Teaching',D.classes.filter(c=>c.teacher===r.name).map(c=>[c.name,c.day+' '+String(c.hour).padStart(2,'0')+':00 · '+c.room])],['Access',[['Role',r.kind],['Can see',r.kind==='Admin'?'Everything in '+r.role.toLowerCase():'Their classes and students'],['Vetting',r.vetted?'Valid to '+mon(r.expires):'Not started']]]].filter(g=>g[1].length),
   actions:!r.vetted?[['Start vetting','shield-check',1]]:[['Message','message-circle',1],['Change role','key-round']]})},
 classes:{area:'Classes',title:'Classes',search:'Search classes, teachers, rooms…',rows:()=>D.classes,
  actions:'<a class="lk" href="#timetable"><i data-lucide="calendar-days"></i>Timetable</a><button class="u-btn sm"><i data-lucide="plus"></i>New class</button>',
  tabs:[['all','All','music',()=>true],['full','Full','users',r=>r.n>=r.cap],['space','Has space','user-plus',r=>r.n<r.cap]],
  chips:[['day','Day',r=>r.day],['teacher','Teacher',r=>r.teacher]],
  sorts:[['time','By day and time',(a,b)=>('SatSunWed'.indexOf(a.day)-'SatSunWed'.indexOf(b.day))||a.hour-b.hour],['fill','Fullest first',(a,b)=>b.n/b.cap-a.n/a.cap],['att','Lowest attendance',(a,b)=>a.att-b.att]],
  text:r=>r.name+' '+r.teacher+' '+r.room,
  cols:[['Class',r=>'<b>'+esc(r.name)+'</b><span class="kind"><i data-lucide="map-pin"></i>'+r.room+'</span>'],['Teacher',r=>avt(r.teacher),'opt'],['When',r=>'<span class="mono">'+r.day+' '+String(r.hour).padStart(2,'0')+':00</span>'],
   ['Enrolled',r=>'<span class="meter"><i style="width:'+Math.round(r.n/r.cap*100)+'%" class="'+(r.n>=r.cap?'full':'')+'"></i></span><span class="age">'+r.n+'/'+r.cap+'</span>'],['Attendance',r=>'<span class="age'+(r.att<80?' bad':'')+'">'+r.att+'%</span>','r']],
  panel:r=>({title:r.name,sub:r.day+' '+String(r.hour).padStart(2,'0')+':00 · '+r.room+' · '+r.teacher,pills:[r.n>=r.cap?dot('wait','Full'):dot('ok',(r.cap-r.n)+' places left')],
   groups:[['Students',D.students.filter(s=>s.classes.includes(r.id)).map(s=>[s.name,s.att+'% attendance'])],['Class',[['Teacher',r.teacher],['Room',r.room],['Capacity',r.n+' of '+r.cap]]]].filter(g=>g[1].length),
   actions:[['Take the register','clipboard-check',1],['Message families','message-circle'],['Add a student','user-plus']]})},
 invoices:{area:'Money',title:'Invoices',search:'Search invoices, families…',rows:()=>D.inv,
  actions:'<a class="lk" href="#prices"><i data-lucide="tag"></i>Price books</a><button class="u-btn sm"><i data-lucide="plus"></i>New invoice</button>',
  stats:()=>{const s=k=>D.inv.filter(i=>i.status===k).reduce((n,i)=>n+i.amount,0);return [['Overdue',naira(s('overdue')),D.inv.filter(i=>i.status==='overdue').length+' invoices','bad'],['Due soon',naira(s('due')),'In the next 7 days',''],['Paid this term',naira(s('paid')),D.inv.filter(i=>i.status==='paid').length+' invoices','ok']]},
  tabs:[['all','All','receipt',()=>true],['overdue','Overdue','triangle-alert',r=>r.status==='overdue'],['due','Due','clock',r=>r.status==='due'],['paid','Paid','circle-check',r=>r.status==='paid'],['draft','Drafts','file-pen',r=>r.status==='draft']],
  chips:[['fam','Family',r=>famById(r.fam).name]],
  sorts:[['due','Due date',(a,b)=>a.due-b.due],['amount','Largest first',(a,b)=>b.amount-a.amount]],
  text:r=>r.id+' '+famById(r.fam).name+' '+famById(r.fam).guardian,
  cols:[['Invoice',r=>'<b class="mono">'+r.id+'</b>'],['Family',r=>avt(famById(r.fam).name,famById(r.fam).guardian)],
   ['Status',r=>dot(...({overdue:['bad','Overdue · '+daysAgo(r.due)],due:['wait','Due '+D.fd(r.due)],paid:['ok','Paid'],draft:['','Draft']})[r.status])],
   ['Due',r=>'<span class="mono">'+D.fd(r.due)+'</span>','opt'],['Amount',r=>'<span class="age">'+naira(r.amount)+'</span>','r']],
  panel:r=>{const f=famById(r.fam);return {title:r.id+' · '+naira(r.amount),sub:f.name+' · due '+D.fd(r.due),
   pills:[dot(...({overdue:['bad','Overdue'],due:['wait','Due soon'],paid:['ok','Paid'],draft:['','Draft']})[r.status])],
   note:r.status==='overdue'&&(NOW-r.due)>60*864e5?['bad','Over 60 days late. The family has had two reminders.']:null,
   groups:[['Invoice',[['For',f.kids.join(', ')+' · DOMI Term'],['Amount',naira(r.amount)],['Due',D.fd(r.due)]]],['Family',[['Guardian',f.guardian],['Phone',f.phone],['Other balance',f.owed&&f.owed!==r.amount?naira(f.owed-r.amount):'None']]]],
   actions:({overdue:[['Send a reminder','bell',1],['Record a payment','banknote'],['Set up a plan','calendar-range']],due:[['Send now','send',1]],paid:[['Send receipt','receipt',1],['Refund','undo-2',0,'d']],draft:[['Send invoice','send',1],['Delete draft','trash-2',0,'d']]})[r.status]}}},
};
const SUB2COLL={applications:'applications',admissions:'applications',members:'members',people:'members',families:'families',staff:'staff',classes:'classes',invoices:'invoices',money:'invoices'};

function collection(page){
 const c=COLL[page],s=cs(page);s.tab=s.tab||c.tabs[0][0];s.sort=s.sort||c.sorts[0][0];
 const all=c.rows();
 let rows=all.filter(c.tabs.find(t=>t[0]===s.tab)[3]);
 Object.entries(s.f).forEach(([k,v])=>{if(!v||!v.length)return;const fn=c.chips.find(x=>x[0]===k)[2];rows=rows.filter(r=>{const x=fn(r);return [].concat(x).some(y=>v.includes(y))})});
 if(s.q){const q=s.q.toLowerCase();rows=rows.filter(r=>c.text(r).toLowerCase().includes(q))}
 rows=rows.slice().sort(c.sorts.find(x=>x[0]===s.sort)[2]);
 const sel=all.find(r=>r.id===s.sel)||null;
 const chips=c.chips.map(ch=>{const v=s.f[ch[0]]||[];return '<span class="fchip'+(v.length?' set':'')+'"><button class="u-chip sm" data-ddo="cf" data-k="'+ch[0]+'" aria-haspopup="listbox" aria-expanded="false">'+(v.length?'<span class="fk">'+ch[1]+'</span>'+esc(v[0])+(v.length>1?' <span class="fm">+'+(v.length-1)+'</span>':''):ic('plus')+ch[1])+'</button>'+(v.length?'<button class="fx-x" data-cclear="'+ch[0]+'" aria-label="Clear '+ch[1]+'">'+ic('x')+'</button>':'')+'</span>'}).join('');
 const body='<div class="pg'+(sel?' with-panel':'')+'">'+head(c.title,c.actions,c.tabs.map(t=>({l:t[1],i:t[2],on:s.tab===t[0],n:all.filter(t[3]).length,href:'javascript:void 0',tab:t[0]})))+
  (c.stats?'<div class="stats three">'+c.stats().map(k=>'<div class="stat"><small>'+k[0]+'</small><b>'+k[1]+'</b><span class="'+k[3]+'">'+k[2]+'</span></div>').join('')+'</div>':'')+
  '<div class="tools"><label class="u-field srch"><span class="in">'+ic('search')+'<input id="cq" data-page="'+page+'" placeholder="'+esc(c.search)+'" value="'+esc(s.q)+'" aria-label="Search"></span></label>'+
  '<button class="sel" data-ddo="csort" aria-haspopup="listbox" aria-expanded="false">'+ic('arrow-down-wide-narrow')+'<span>'+c.sorts.find(x=>x[0]===s.sort)[1]+'</span>'+ic('chevron-down')+'</button></div>'+
  (chips?'<div class="u-chips adds">'+chips+(Object.values(s.f).some(v=>v&&v.length)?'<button class="lk sm" data-cclear="all">Clear filters</button>':'')+'</div>':'')+
  '<section class="card">'+(rows.length?'<table class="tb"><thead><tr>'+c.cols.map(col=>'<th class="'+(col[2]||'')+'">'+col[0]+'</th>').join('')+'</tr></thead><tbody>'+
   rows.map(r=>'<tr data-rec="'+r.id+'" class="'+(s.sel===r.id?'on':'')+'">'+c.cols.map(col=>'<td class="'+(col[2]||'')+'">'+col[1](r)+'</td>').join('')+'</tr>').join('')+'</tbody></table>'
   :'<div class="u-empty"><div class="art">'+ic('search-x')+'</div><h2>Nothing matches</h2><p>'+(s.q?'No results for “'+esc(s.q)+'”. ':'')+'Try another tab or clear the filters.</p></div>')+'</section>'+
  '<p class="foot">'+pl(rows.length,'result')+' of '+all.length+'</p></div>'+(sel?recPanel(c.panel(sel),page):'');
 shell(location.hash.slice(1).split('/')[0]||page,[c.area,c.title].filter((v,k,a)=>a.indexOf(v)===k),body);
 const q=$('#cq');if(q&&S.cfocus){q.focus();q.setSelectionRange(q.value.length,q.value.length);S.cfocus=false}
}
function recPanel(p,page){
 const enter=S.enter;S.enter=false;
 return '<aside class="panel'+(enter?' enter':'')+(S.full?' full':'')+'" aria-label="'+esc(p.title)+'"><div class="pn-b">'+
  '<header class="pn-top"><div class="pn-tt"><h2>'+esc(p.title)+'</h2><p>'+esc(p.sub)+'</p></div><button class="ap-btn" data-a="expand" aria-pressed="'+!!S.full+'" aria-label="'+(S.full?'Back to side panel':'Expand to full page')+'">'+ic(S.full?'minimize-2':'maximize-2')+'</button><button class="ap-btn" data-crec-close aria-label="Close">'+ic('x')+'</button></header>'+
  '<div class="pn-pills">'+p.pills.filter(Boolean).map(x=>x.startsWith('<span class="sd')?x.replace('<span class="sd','<span class="pill'):x).join('')+'</div>'+
  (p.note?'<div class="u-banner '+p.note[0]+'">'+ic(p.note[0]==='bad'?'triangle-alert':'info')+'<span>'+esc(p.note[1])+'</span></div>':'')+
  p.groups.map(g=>'<section class="gc"><div class="gc-h"><b>'+esc(g[0])+'</b></div>'+g[1].map(f=>'<div class="gc-r"><small>'+esc(f[0])+'</small><span>'+esc(f[1])+'</span></div>').join('')+'</section>').join('')+
  '</div><footer class="pn-f"><div class="pn-row dec">'+p.actions.slice(0,2).map(a=>'<button class="u-btn'+(a[2]?'':a[3]==='d'?' d':' t')+'" data-cact="'+esc(a[0])+'">'+ic(a[1])+esc(a[0])+'</button>').join('')+(p.actions.length>2?'<button class="ap-btn more" data-ddo="cmore" aria-haspopup="menu" aria-expanded="false" aria-label="More actions">'+ic('ellipsis')+'</button>':'')+'</div></footer></aside>';
}
MENUS.cf=b=>{const page=curColl(),c=COLL[page],s=cs(page),ch=c.chips.find(x=>x[0]===b.dataset.k);const vals=[...new Set(c.rows().flatMap(r=>[].concat(ch[2](r))))].sort();
 return {title:'Filter by '+ch[1].toLowerCase(),multi:true,selected:s.f[ch[0]]||[],items:vals.map(v=>({id:v,label:v,count:c.rows().filter(r=>[].concat(ch[2](r)).includes(v)).length})),onPick:ids=>{s.f[ch[0]]=ids;render()}}};
MENUS.csort=()=>{const page=curColl(),c=COLL[page],s=cs(page);return {title:'Order',selected:[s.sort],items:c.sorts.map(x=>({id:x[0],label:x[1]})),onPick:id=>{s.sort=id;render()}}};
MENUS.cmore=()=>{const page=curColl(),c=COLL[page],s=cs(page),r=c.rows().find(x=>x.id===s.sel),p=c.panel(r);return {align:'end',items:p.actions.slice(2).map(a=>({id:a[0],label:a[0],icon:a[1],danger:a[3]==='d'})),onPick:id=>toast(id+' — '+p.title)}};
let curColl=()=>SUB2COLL[location.hash.slice(1).split("/")[0]];
document.addEventListener('click',e=>{
 const page=curColl();if(!page)return;const s=cs(page);
 const tab=e.target.closest('.tab');if(tab&&tab.dataset.tab){e.preventDefault();s.tab=tab.dataset.tab;s.sel=null;render();return}
 const cl=e.target.closest('[data-cclear]');if(cl){e.preventDefault();e.stopPropagation();const k=cl.dataset.cclear;if(k==='all')s.f={};else delete s.f[k];render();return}
 if(e.target.closest('[data-crec-close]')){e.stopPropagation();s.sel=null;S.full=false;render();return}
 const act=e.target.closest('[data-cact]');if(act){e.stopPropagation();toast(act.dataset.cact+' — '+(COLL[page].panel(COLL[page].rows().find(r=>r.id===s.sel)).title));return}
 const tr=e.target.closest('tr[data-rec]');if(tr&&!e.target.closest('button')){S.enter=!s.sel&&document.documentElement.dataset.input!=='key';s.sel=tr.dataset.rec;render();return}
},true);
document.addEventListener('input',e=>{if(e.target.id==='cq'){const s=cs(e.target.dataset.page);s.q=e.target.value;S.cfocus=true;render()}});
document.addEventListener('keydown',e=>{const page=curColl();if(!page||/INPUT|TEXTAREA/.test(document.activeElement.tagName)||Dd.isOpen||location.hash.slice(1).split('/')[1])return;const s=cs(page);
 if(e.key==='Escape'&&s.sel){e.preventDefault();e.stopImmediatePropagation();if(S.full){setFull(false);return}s.sel=null;render();return}
 if(e.key==='/'||e.key==='s'){const q=$('#cq');if(q){e.preventDefault();e.stopImmediatePropagation();q.focus()}return}
 if(e.key==='j'||e.key==='k'){const ids=[...document.querySelectorAll('tr[data-rec]')].map(t=>t.dataset.rec);if(!ids.length)return;e.preventDefault();e.stopImmediatePropagation();const i=ids.indexOf(s.sel);s.sel=ids[Math.max(0,Math.min(ids.length-1,i<0?0:i+(e.key==='j'?1:-1)))];render();document.querySelector('tr.on')?.scrollIntoView({block:'nearest'})}
},true);
