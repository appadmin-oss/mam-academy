/* ── Classes, rebuilt: every class has a full record (Overview · Students · Sessions · Plan · Waiting),
   and the list says what each class needs. Registers come from the door and Google Meet, so nothing here
   asks anyone to "take" a register. ── */
const TERM_START=new Date(2026,8,21),TERM_WEEKS=12;
const termWeek=d=>Math.max(1,Math.min(TERM_WEEKS,Math.floor((d-TERM_START)/(7*864e5))+1));
const courseOf=k=>{const n=k.name.split(/[ ·]/)[0];return n==='Strings'?'Violin':n};
const CPLAN={
 Piano:['Posture, hand shape, five-finger C','C major scale, hands separately','Reading in treble clef','Bass clef, left hand patterns','Hands together: first piece','Dynamics: p, f, crescendo','Mid-term review','Staccato and legato','G major and F major','Pedal: when and how little','Performance piece: phrasing','Showcase run-through'],
 Guitar:['Holding the guitar, open strings','E minor and G chords','Strumming patterns in 4/4','C and D chords, clean changes','Reading tab and the stave','Fingerpicking: thumb and three fingers','Mid-term review','Romanza: first 16 bars','Barre shapes: an introduction','Romanza: bass notes ringing','Playing with others','Showcase run-through'],
 Violin:['Bow hold, open strings','First finger pattern on A and E','D major scale','Long, even bows','Slurs across two notes','Reading: rhythms in 3/4','Mid-term review','Second finger pattern','Ensemble: listening and tuning','Dynamics with the bow','Performance piece','Showcase run-through'],
 Drums:['Grip, posture and the kit','Single strokes and counting','Rock beat 1','Fills in four','Hi-hat control','Reading rhythm notation','Mid-term review','Rock beat 2 with fills','Playing to a click','Dynamics on the kit','Band piece','Showcase run-through'],
 Voice:['Breath and posture','Warm-ups and the vowel shapes','Unison song 1','Two-part harmony','Diction and consonants','Reading the score','Mid-term review','Blend and balance','Solo lines','Expression and story','Concert repertoire','Showcase run-through'],
 Theory:['Note values and time signatures','Major scales and key signatures','Intervals: number and quality','Minor scales (harmonic, melodic)','Chords: tonic, subdominant, dominant','Cadences','Mid-term test','Transposition','Ornaments','Terms and signs','Mock paper','Exam technique']};
const planOf=k=>CPLAN[courseOf(k)]||CPLAN.Piano;

/* attendance per student, from the registers the door and Meet filled in */
function attOf(k,id){const st=STU.find(x=>x.id===id);if(st&&st.att!=null)return st.att;let on=0,all=0;for(let w=-8;w<=0;w++)sessionsOf(w).filter(s=>s.cls.id===k.id&&!s.cancelled).forEach(s=>{seedReg(s);const r=RG[s.id];if(!r||r[id]==null)return;all++;if(r[id]==='present'||r[id]==='late')on++});return all?Math.round(on/all*100):null}
function lastSeen(k,id){for(let w=0;w>=-8;w--){const ss=sessionsOf(w).filter(s=>s.cls.id===k.id&&!s.cancelled).reverse();for(const s of ss){seedReg(s);const r=RG[s.id];if(r&&(r[id]==='present'||r[id]==='late'))return s}}return null}
const nextOf=k=>{for(let w=0;w<=3;w++){const s=sessionsOf(w).find(s=>s.cls.id===k.id&&!s.cancelled&&endOf(s)>NOW);if(s)return s}return null};
const waitOf=k=>WAIT.filter(w=>w.cls===k.id);
const whenS=s=>DAYS[s.day]+' '+s.date.getDate()+' '+s.date.toLocaleDateString('en-GB',{month:'short'})+' · '+hh(s.hour);

/* what a class needs, most urgent first */
function classSignals(k){const out=[];
 const away=[1,2].flatMap(w=>sessionsOf(w)).find(s=>s.cls.id===k.id&&s.away&&!s.cover&&!s.cancelled);
 if(away)out.push({tone:'bad',i:'user-x',tag:'Needs cover',t:k.teacher+' is away '+whenS(away),s:'No cover yet. Families hear nothing until you choose.',go:'Arrange cover'});
 const wl=waitOf(k);if(k.n>=k.cap&&wl.length)out.push({tone:'wait',i:'users',tag:wl.length+' waiting',t:'Full, with '+pl(wl.length,'child','children')+' waiting',s:'Longest wait '+daysAgo(wl[0].since)+'. A second group would take them all.',go:'Open a second group'});
 else if(k.n<k.cap&&wl.length)out.push({tone:'wait',i:'user-plus',tag:'Offer a place',t:(k.cap-k.n)+' free, '+wl.length+' waiting',s:wl[0].stu+' is first on the list.',go:'Offer the place'});
 const ro=rosterOf(k),low=ro.map(x=>({x,a:attOf(k,x.id)})).filter(o=>o.a!=null&&o.a<75);
 if(low.length)out.push({tone:'wait',i:'trending-down',tag:pl(low.length,'student')+' under 75%',t:pl(low.length,'student')+' under 75% attendance',s:low.map(o=>o.x.name.split(' ')[0]+' '+o.a+'%').join(', '),go:'Message their families'});
 const mk=MAKEUPS.filter(m=>m.cls===k.id&&m.st==='open');if(mk.length)out.push({tone:'',i:'calendar-plus',tag:pl(mk.length,'make-up'),t:pl(mk.length,'make-up')+' to book',s:mk.map(m=>m.stu).join(', '),go:'Book make-ups'});
 const en=ENROL.filter(e=>e.course===k.name&&e.st==='pending');if(en.length)out.push({tone:'',i:'inbox',tag:pl(en.length,'request'),t:pl(en.length,'request')+' to join',s:en.map(e=>e.stu+' · '+e.from).join(', '),go:'Review requests'});
 return out}

const CL_WEEK=termWeek(NOW);
const clBase=COLL.classes;
COLL.classes=Object.assign({},clBase,{
 stats:()=>{const all=D.classes,seats=all.reduce((n,k)=>n+k.cap,0),used=all.reduce((n,k)=>n+k.n,0),need=all.filter(k=>classSignals(k).some(s=>s.tone==='bad'||s.tone==='wait')).length,wl=WAIT.length;
  return [['Seats filled',Math.round(used/seats*100)+'%',used+' of '+seats+' places',''],['Waiting',String(wl),wl?'Across '+pl(new Set(WAIT.map(w=>w.cls)).size,'class','classes'):'No one waiting',wl?'bad':''],['Need a look',String(need),need?'Cover, waits or attendance':'All classes on track',need?'bad':'ok']]},
 tabs:[['all','All','music',()=>true],['need','Needs a look','circle-alert',r=>classSignals(r).length>0],['full','Full','users',r=>r.n>=r.cap],['space','Has space','user-plus',r=>r.n<r.cap],['online','Online & hybrid','globe',r=>r.mode&&r.mode!=='onsite']],
 cols:[clBase.cols[0],clBase.cols[1],clBase.cols[2],clBase.cols[3],
  ['Needs',r=>{const s=classSignals(r)[0];return s?'<span class="cl-need '+s.tone+'">'+ic(s.i)+esc(s.tag)+'</span>':'<span class="cl-need ok">'+ic('check')+'On track</span>'}],
  clBase.cols[4]],
 brief:k=>{const sig=classSignals(k),n=nextOf(k),p=COLL.classes.panel(k);
  return {title:k.name,sub:k.day+' '+hh(k.hour)+' · '+k.room+' · '+k.teacher,fullLabel:'Open the class',
   pills:[(k.n>=k.cap?dot('wait','Full'):dot('ok',(k.cap-k.n)+' places left')).replace('<span class="sd','<span class="pill'),k.mode&&k.mode!=='onsite'?'<span class="pill">'+ic('globe')+(k.mode==='hybrid'?'Hybrid':'Online')+'</span>':''],
   stats:[['Enrolled',k.n+'/'+k.cap,''],['Attendance',k.att+'%',k.att<85?'bad':''],['Week',CL_WEEK+' of '+TERM_WEEKS,'']],
   extra:sig.length?'<ul class="g2-l cl-sig">'+sig.map(s=>'<li class="'+s.tone+'">'+ic(s.i)+'<span><b>'+esc(s.t)+'</b><small>'+esc(s.s)+'</small></span><button class="g2-go" data-cact="'+esc(s.go)+'">'+esc(s.go)+'</button></li>').join('')+'</ul>':'<p class="bf-alert ok">'+ic('circle-check')+'<span>On track. Nothing needs you for this class.</span></p>',
   sections:[{h:'Next session',rows:n?[['When',whenS(n)],['Where',n.room+(n.moved?' · moved':'')],['Teacher',n.teacher+(n.cover?' (cover)':'')],['Register',isOnline(n)?'Fills from Google Meet joins':'Fills from the check-in desk']]:[['When','Nothing scheduled']]},
    {h:'This week in the plan',rows:[['Week '+CL_WEEK,planOf(k)[CL_WEEK-1]],['Next week',planOf(k)[CL_WEEK]||'Term ends']]},
    {h:'Students',rows:rosterOf(k).slice(0,6).map(x=>{const a=attOf(k,x.id);return [x.name,a==null?'New':a+'%']}).concat(k.n>6?[['…','and '+(k.n-6)+' more']]:[])}],
   actions:p.actions}},
 panel:k=>{const p=clBase.panel(k),sig=classSignals(k),ro=rosterOf(k),wl=waitOf(k),n=nextOf(k),plan=planOf(k);
  p.actions=[['Message families','message-circle',1],['Add a student','user-plus'],['Arrange cover','repeat'],['Change time or room','calendar-cog'],['Open a second group','copy-plus'],['Open the timetable','calendar-days']];
  p.kpis=[['Enrolled',k.n+' of '+k.cap,k.n>=k.cap?'wait':''],['Attendance',k.att+'%',k.att<85?'bad':''],['Waiting',String(wl.length),wl.length?'wait':''],['Next',n?whenS(n):'—','']];
  p.notes=sig.filter(s=>s.tone==='bad').map(s=>['bad',s.t+'. '+s.s]);
  p.tabs=[['overview','Overview'],['students','Students · '+ro.length],['sessions','Sessions'],['plan','Plan'],['waiting','Waiting · '+wl.length]];
  p.body=tab=>{
   if(tab==='students')return [{h:'Students',sub:'Attendance comes from the door and Google Meet. Last seen is the last session they were marked here.',table:{cols:['Student','Attendance','Last seen','Since',''],rows:ro.map(x=>{const a=attOf(k,x.id),ls=lastSeen(k,x.id);return ['<b>'+esc(x.name)+'</b>','<span class="age'+(a!=null&&a<75?' bad':'')+'">'+(a==null?'New':a+'%')+'</span>',ls?DAYS[ls.day]+' '+ls.date.getDate()+' '+ls.date.toLocaleDateString('en-GB',{month:'short'}):'—',x.stu&&x.stu.joined?new Date(x.stu.joined).toLocaleDateString('en-GB',{month:'short',year:'numeric'}):'—',x.stu?'<a class="g2-go" href="#members/'+x.stu.id+'">Open</a>':'']})}}];
   if(tab==='sessions'){const L=[];for(let w=-4;w<=3;w++)sessionsOf(w).filter(s=>s.cls.id===k.id).forEach(s=>{seedReg(s);L.push(s)});
    return [{h:'Sessions',sub:'Four weeks back, three ahead.',table:{cols:['When','Room','Teacher','Register'],rows:L.map(s=>{const r=RG[s.id],past=endOf(s)<=NOW,here=r?Object.values(r).filter(v=>v==='present'||v==='late').length:0;
     return ['<b>'+whenS(s)+'</b>'+(s.w===0&&!past?' <span class="cl-need wait">Today</span>':''),'<span>'+esc(s.room)+(s.moved?' · moved':'')+'</span>','<span>'+esc(s.teacher)+'</span>'+(s.cover?' · cover':s.away?' · <span class="age bad">away</span>':''),
      s.cancelled?'<span class="age bad">Cancelled · '+esc(s.cancelled)+'</span>':past?(r?'<span>'+here+' of '+Object.keys(r).length+' here · '+(isOnline(s)?'Meet':'door')+'</span>':'<span class="age bad">No scans</span>'):'<span class="age">Fills itself on the day</span>']})}}]}
   if(tab==='plan')return [{h:'DOMI Term plan',sub:courseOf(k)+' · week '+CL_WEEK+' of '+TERM_WEEKS+'. Teachers tick weeks off from their portal; families see the topic, not the notes.',list:plan.map((t,i)=>({i:i+1<CL_WEEK?'circle-check':i+1===CL_WEEK?'circle-dot':'circle',t:'Week '+(i+1)+' · '+t,s:i+1<CL_WEEK?'Done':i+1===CL_WEEK?'This week':'',tone:i+1===CL_WEEK?'now':''}))}];
   if(tab==='waiting')return wl.length?[{h:'Waiting list',sub:k.n>=k.cap?'The class is full. Offer a place when one frees up, or open a second group.':'There is space: offer it to the first on the list.',list:wl.map(w=>({i:'user-round',t:w.pos+'. '+w.stu,s:'Waiting '+daysAgo(w.since),go:k.n<k.cap?'Offer the place':'Open a second group'}))}]:[{h:'Waiting list',quote:'No one is waiting for this class.'}];
   return [{h:'What needs you',list:sig.length?sig.map(s=>({i:s.i,t:s.t,s:s.s,go:s.go,tone:s.tone==='bad'?'bad':''})):[{i:'circle-check',t:'Nothing. This class is on track.',s:'Attendance, cover and places all look fine.'}]},
    {h:'Next session',rows:n?[['When',whenS(n)],['Where',n.room+(n.moved?' · moved this week':'')],['Teacher',n.teacher+(n.cover?' (cover)':'')],['Register',isOnline(n)?'Fills from Google Meet joins':'Fills from the check-in desk']]:[['When','Nothing scheduled']]},
    {h:'This week in the plan',rows:[['Week '+CL_WEEK,plan[CL_WEEK-1]],['Next week',plan[CL_WEEK]||'Term ends'],['Hand-ins',(ASSIGN.filter(a=>a.cls===k.name).map(a=>a.t+' · '+a.in+'/'+a.of+' in').join(', ')||'None set')]]},
    {h:'Class',rows:[['Teacher',k.teacher],['Room',k.room],['Day and time',k.day+' '+hh(k.hour)],['Places',k.n+' of '+k.cap],['Mode',k.mode==='online'?'Online · Google Meet':k.mode==='hybrid'?'Hybrid':'At the centre']]}]};
  return p}});

/* actions */
const famsOf=k=>[...new Set(rosterOf(k).filter(x=>x.stu).map(x=>x.stu.fam))];
const msgFamilies=(k,who,lead)=>Modal.open({title:'Message '+(who?'these families':k.name+' families'),sub:(who?who.length:rosterOf(k).length)+' students · WhatsApp first, email if there’s no WhatsApp',
 fields:[{id:'b',l:'Message',type:'textarea',req:1,v:lead||'Hello {first},\n\n'}],submit:'Send',onSave:()=>{render();toast('Sent to '+pl(who?who.length:famsOf(k).length||k.n,'family','families'))}});
PACT.classes={
 'Message families':k=>msgFamilies(k),
 'Message their families':k=>{const low=rosterOf(k).filter(x=>{const a=attOf(k,x.id);return a!=null&&a<75});msgFamilies(k,low,'Hello {first},\n\nWe’ve missed {child} at '+k.name+' a few times this term. Is everything alright? If Saturdays have become hard, reply and we’ll look at another time or an online class.\n\n')},
 'Add a student':k=>{if(k.n>=k.cap)return Modal.open({title:k.name+' is full',intro:'Add them to the waiting list instead. They’ll be offered the next place, in order.',fields:[{id:'s',l:'Student',type:'select',req:1,opts:STU.filter(s=>!s.classes.includes(k.id)).map(s=>s.name)}],submit:'Add to the waiting list',onSave:v=>{WAIT.push({id:'wl'+Date.now(),stu:v.s,cls:k.id,pos:waitOf(k).length+1,since:NOW});render();toast(v.s+' is number '+waitOf(k).length+' on the list')}});
  Modal.open({title:'Add a student to '+k.name,intro:k.day+' '+hh(k.hour)+' · '+(k.cap-k.n)+' places left. The family gets the class time, room and fee change.',fields:[{id:'s',l:'Student',type:'select',req:1,opts:STU.filter(s=>!s.classes.includes(k.id)).map(s=>s.name)}],submit:'Add',
   onSave:v=>{const s=STU.find(x=>x.name===v.s);if(s)s.classes.push(k.id);k.n++;render();toast(v.s+' added. Their family has been told.',()=>{if(s)s.classes=s.classes.filter(c=>c!==k.id);k.n--;render()})}})},
 'Offer the place':k=>{const w=waitOf(k)[0];if(!w)return toast('No one is waiting');Modal.open({title:'Offer '+w.stu+' a place',intro:'They have 48 hours to accept from the family portal. If they don’t, the place goes to the next person.',fields:[],submit:'Send the offer',onSave:()=>{w.offered=NOW;WAIT.splice(WAIT.indexOf(w),1);WAIT.filter(x=>x.cls===k.id).forEach((x,i)=>x.pos=i+1);render();toast('Offer sent to '+w.stu+'’s family')}})},
 'Open a second group':k=>{const wl=waitOf(k),rooms=['Room 1','Room 2','Room 3','Room 4','Studio','Hall','Online'];
  Modal.open({title:'Open a second '+k.name+' group',intro:'Same course and plan. '+(wl.length?pl(wl.length,'child','children')+' on the waiting list will be offered places first.':''),
   fields:[{id:'n',l:'Name',v:k.name+' · B',req:1},{id:'t',l:'Teacher',type:'select',opts:[...new Set(D.classes.map(c=>c.teacher))],v:k.teacher,half:1},{id:'r',l:'Room',type:'select',opts:rooms,v:k.room==='Room 4'?'Room 3':k.room,half:1},{id:'d',l:'Day',type:'select',opts:['Sat','Sun','Wed'],v:k.day,half:1},{id:'h',l:'Start',type:'select',opts:['09','10','11','12','13','14','15','16','17'],v:String(k.hour+1).padStart(2,'0'),half:1},{id:'c',l:'Places',v:String(k.cap),half:1}],submit:'Open the group',
   onSave:v=>{const id='k'+(D.classes.length+30),c={id,name:v.n,teacher:v.t,day:v.d,hour:+v.h,room:v.r,n:0,cap:+v.c||k.cap,att:0,mode:v.r==='Online'?'online':'onsite',dur:k.dur||1};D.classes.push(c);wl.forEach(w=>{w.cls=id});render();toast(v.n+' opened'+(wl.length?' · '+pl(wl.length,'offer')+' sent':''))}})},
 'Arrange cover':()=>{location.hash='timetable'},'Change time or room':()=>{location.hash='timetable'},'Open the timetable':()=>{location.hash='timetable'},
 'Book make-ups':()=>{location.hash='makeups'},'Review requests':()=>{location.hash='enrolments'}};
/* go-buttons inside the record use the same actions */
window.addEventListener('click',e=>{const b=e.target.closest('.g2-go');if(!b||b.dataset.cact||b.tagName==='A')return;const page=curColl();if(page!=='classes')return;const fn=PACT.classes[b.textContent.trim()];if(!fn)return;e.preventDefault();e.stopImmediatePropagation();fn(rowOf('classes'))},true);
