/* ── Rebuild (7 Dec): the instructor portal is class-first; a class is a course page with a stream;
   the student's Today is one clear goal and three cards. ── */

/* ═══ Instructor: sidebar ═══ */
(()=>{const all={};PNAV.teach.forEach(g=>g[1].forEach(x=>{all[x[0]]=x}));const g=k=>all[k];
 const cls=T_CLS.map(c=>['classroom-'+c.id,c.name]);
 PNAV.teach.length=0;
 PNAV.teach.push([null,[g('today')||['today','Today','sun'],['classroom','My classes','school',{subs:cls}],g('students')||['students','Students','users'],g('messages')||['messages','Messages','message-circle']].filter(Boolean)],
  ['Me',['earnings','availability','training','account','handbook'].map(g).filter(Boolean)],
  ['Academy',['space','recitals','notices','resources'].map(g).filter(Boolean)])})();

/* ═══ Instructor: a class, everything inside it ═══ */
const TC={tab:'overview',reg:null,wk:null};
const tcSess=(k,ws)=>ws.flatMap(w=>sessionsOf(w)).filter(s=>s.cls===k).sort((a,b)=>startOf(a)-startOf(b));
function tcHead(k,tab){const nx=nextOf(k),online=k.mode&&k.mode!=='onsite';
 const tabs=[['overview','Overview'],['plan','Plan'],['register','Register'],['work','Classwork'],['marks','Marks'],['people','People']];
 return '<header class="tc2-h"><span class="tcl-ic">'+ic(SPX_IC[courseOf(k)]||'music')+'</span><div><h1>'+esc(k.name)+'</h1><p>'+esc(k.day+' '+hh(k.hour)+' · '+(online?'Online · Google Meet':k.room)+' · '+k.n+' of '+k.cap+' students')+'</p></div><span class="sp"></span>'+(online?'<button class="u-btn s" data-spmeet>'+ic('video')+'Meet link</button>':'')+'<button class="u-btn" data-tcmsg="'+k.id+'">'+ic('message-square')+'Message families</button></header>'+
  '<nav class="tc2-tabs" role="tablist">'+tabs.map(t=>'<a role="tab" aria-selected="'+(tab===t[0])+'" class="'+(tab===t[0]?'on':'')+'" href="#teach/classroom-'+k.id+'/'+t[0]+'">'+t[1]+'</a>').join('')+'</nav>'}
function tcOverview(k){const S=spx(k),up=tcSess(k,[0,1,2]).filter(s=>endOf(s)>NOW&&!s.cancelled),nx=up[0],L=nx?lpGet(nx):null,ro=rosterOf(k),low=ro.filter(r=>r.stu&&r.stu.att!=null&&r.stu.att<75),mark=S.posts.filter(p=>p.task&&!p.mark&&!p.removed&&!p.waiting);
 const sig=[];if(L&&['none','draft','changes'].includes(L.st))sig.push(['notebook-pen',L.st==='changes'?'The reviewer asked for changes to the plan':'The next lesson needs a plan','#teach/plan/'+L.sid,L.st==='changes'?'Make changes':'Write the plan']);
 if(mark.length)sig.push(['pen-line',pl(mark.length,'hand-in')+' to mark','#teach/classroom-'+k.id+'/work','Mark']);
 tcSess(k,[-2,-1,0]).filter(s=>endOf(s)<=NOW&&!s.cancelled&&lpGet(s).st==='unlogged').forEach(s=>sig.push(['clipboard-check','Log '+D.fd(s.date),'#teach/plan/'+sid(s),'Log it']));
 if(low.length)sig.push(['trending-down',pl(low.length,'student')+' under 75% attendance: '+low.map(r=>r.name.split(' ')[0]).join(', '),'#teach/classroom-'+k.id+'/people','See them']);
 const next=nx?'<section class="tc2-next"><div class="tc2-nd"><small>'+DAYS[nx.day]+'</small><b>'+nx.date.getDate()+'</b><em>'+hh(nx.hour)+'</em></div><div class="tc2-nb"><small>Next lesson · week '+lpWeek(nx)+'</small><h2>'+esc(lpTopic(nx))+'</h2><ul class="tc2-chk">'+
  [[L.st==='approved'||L.st==='submitted',L.st==='approved'?'Plan approved':L.st==='submitted'?'Plan with the reviewer':'No plan yet'],[S.task.due>startOf(nx)||spxDone(S,S.task)>=S.task.of,'Hand-ins '+spxDone(S,S.task)+' of '+S.task.of],[!nx.away,nx.away?'You’re marked away':'You’re teaching'],[true,k.n+' students · none reported away']].map(x=>'<li class="'+(x[0]?'ok':'no')+'">'+ic(x[0]?'circle-check':'circle-dashed')+esc(x[1])+'</li>').join('')+'</ul></div><a class="u-btn" href="#teach/plan/'+L.sid+'">'+(L.st==='none'?'Write the plan':'Open the plan')+'</a></section>':'';
 const obj=nx?lpGet(nx).plan.obj:[];
 return next+(sig.length?'<section class="tc2-sec"><h3>Needs you</h3>'+sig.map(x=>'<a class="tc2-sig" href="'+x[2]+'">'+ic(x[0])+'<span>'+esc(x[1])+'</span><em>'+x[3]+ic('arrow-right')+'</em></a>').join('')+'</section>':'<section class="tc2-sec"><p class="tc2-ok">'+ic('circle-check')+'Nothing needs you in this class.</p></section>')+
  '<div class="tc2-two"><section class="tc2-sec"><h3>This week’s objectives</h3><ol class="tc2-ol">'+obj.map(o=>'<li>'+esc(o)+'</li>').join('')+'</ol></section>'+
  '<section class="tc2-sec"><h3>The class this term</h3><div class="tc2-kpi"><span><b>'+(k.att||91)+'%</b><small>attendance</small></span><span><b>'+(CL_WEEK-1)+' of 12</b><small>weeks taught</small></span><span><b>'+spxDone(S,S.task)+'/'+S.task.of+'</b><small>handed in this week</small></span></div></section></div>'}
function tcPlan(k){const ss=tcSess(k,[-10,-9,-8,-7,-6,-5,-4,-3,-2,-1,0,1,2]),byW={};ss.forEach(s=>{(byW[lpWeek(s)]=byW[lpWeek(s)]||[]).push(s)});const S=spx(k),open=TC.wk==null?CL_WEEK+1:TC.wk;
 return '<p class="t3-sum">The term week by week. Each lesson is planned, reviewed, taught, logged and signed off. Open a week to see it.</p><div class="cp-weeks">'+planOf(k).slice(0,12).map((t,i)=>{const wk=i+1,s=(byW[wk]||[])[0],L=s?lpGet(s):null,isOpen=open===wk,now=wk===CL_WEEK+1||(s&&endOf(s)>NOW&&startOf(s)<+NOW+7*864e5);
  return '<section class="cp-w'+(isOpen?' open':'')+(now?' now':'')+'"><button class="cp-wh" data-tcwk="'+wk+'"><span class="cp-n">'+wk+'</span><span class="cp-t"><b>'+esc(t)+'</b><small>'+(s?D.fd(s.date)+' · '+hh(s.hour):'Not scheduled')+'</small></span>'+(L?lpChip(L):'')+ic(isOpen?'chevron-up':'chevron-down')+'</button>'+
   (isOpen&&L?'<div class="cp-wb"><div><h4>Objectives</h4><ol>'+L.plan.obj.map(o=>'<li>'+esc(o)+'</li>').join('')+'</ol></div><div><h4>Lesson</h4><ul class="cp-flow">'+L.plan.act.map(a=>'<li><span>'+a[0]+' min</span>'+esc(a[1])+'</li>').join('')+'</ul></div><div><h4>Task</h4><p>'+esc(L.plan.hw)+'</p><h4>Materials</h4><p>'+L.plan.mat.map(esc).join('<br>')+'</p></div>'+
    '<div class="cp-act"><a class="u-btn" href="#teach/plan/'+L.sid+'">'+(endOf(s)<=NOW?(L.st==='unlogged'?'Log the lesson':'Open the log'):L.st==='none'?'Write the plan':'Open the plan')+'</a>'+(L.log.length?'<small>'+esc(L.log[L.log.length-1].what)+' · '+esc(L.log[L.log.length-1].by.split(' · ')[0])+' · '+D.fd(L.log[L.log.length-1].at)+'</small>':'')+'</div></div>':'')+'</section>'}).join('')+'</div>'}
function tcRegister(k){const ss=tcSess(k,[-4,-3,-2,-1,0]).filter(s=>endOf(s)<=NOW&&!s.cancelled).reverse(),ro=rosterOf(k);
 return '<p class="t3-sum">Registers come from the door scanner and Google Meet. Correct one only if the record is wrong; the change is kept with your name.</p><div class="tc2-reg">'+ss.map(s=>{seedReg(s);const r=RG[s.id]||{},v=Object.values(r),here=v.filter(x=>x==='present'||x==='late').length,open=TC.reg===s.id;
  return '<section class="cp-w'+(open?' open':'')+'"><button class="cp-wh" data-tcreg="'+s.id+'"><span class="cp-n sm">'+s.date.getDate()+'</span><span class="cp-t"><b>'+D.fd(s.date)+' · week '+lpWeek(s)+'</b><small>'+here+' of '+v.length+' here'+(v.filter(x=>x==='late').length?' · '+v.filter(x=>x==='late').length+' late':'')+'</small></span><span class="tc2-bar"><i style="width:'+Math.round(here/Math.max(1,v.length)*100)+'%"></i></span>'+ic(open?'chevron-up':'chevron-down')+'</button>'+
   (open?'<div class="tc2-rg">'+Object.keys(r).map(n=>'<span class="tc2-p '+r[n]+'">'+avS(n)+'<b>'+esc(n)+'</b><em>'+({present:'Here',late:'Late',absent:'Absent',excused:'Excused'}[r[n]]||r[n])+'</em></span>').join('')+'</div>':'')+'</section>'}).join('')+'</div>'}
function tcPeople(k){const ro=rosterOf(k);
 return '<div class="tc2-ppl"><div class="tc2-pr hd"><span>Student</span><span>Attendance</span><span>Latest band</span><span>Family</span><span></span></div>'+ro.map((r,i)=>{const att=r.stu&&r.stu.att!=null?r.stu.att:88-(i*7)%20,g=r.stu?msGuardian(r.name):null;
  return '<div class="tc2-pr">'+'<span class="tc2-pn">'+avS(r.name)+'<b>'+esc(r.name)+'</b></span><span><i class="tc2-att'+(att<75?' bad':'')+'" style="--w:'+att+'%"></i>'+att+'%</span><span>'+(['Secure','Working','Strong','Secure'][i%4])+'</span><span>'+esc(g||'—')+'</span><span>'+(r.stu?'<a class="lk sm" href="#teach/student/'+r.stu.id+'">Record</a>':'')+'</span></div>'}).join('')+'</div>'}
function tcClass(k,tab){if(SPXS.cls!==k.id){SPXS.cls=k.id}TC.tab=tab;let body='';
 if(tab==='overview')body=tcOverview(k);if(tab==='plan')body=tcPlan(k);if(tab==='register')body=tcRegister(k);if(tab==='people')body=tcPeople(k);
 if(tab==='work'||tab==='marks'){SPXS.tab=tab;body='<div class="spx tc2-sx">'+classMain(k).body+'</div>'}
 shell('classroom-'+k.id,['My classes',k.name],'<div class="pg tc2">'+tcHead(k,tab)+'<div class="tc2-b">'+body+'</div></div>')}
function tcList(){const nxt=c=>{const s=tcSess(c,[0,1,2]).find(x=>endOf(x)>NOW&&!x.cancelled);return s};
 const L=T_CLS.slice().sort((a,b)=>((nxt(a)?startOf(nxt(a)):9e15)-(nxt(b)?startOf(nxt(b)):9e15)));
 shell('classroom',['My classes'],'<div class="pg tc2"><header class="tc2-h"><div><h1>My classes</h1><p>'+pl(T_CLS.length,'class','classes')+' · '+T_CLS.reduce((a,c)=>a+c.n,0)+' students</p></div></header><div class="tc2-cards">'+L.map(c=>{const s=nxt(c),Lp=s?lpGet(s):null,S=spx(c),m=S.posts.filter(p=>p.task&&!p.mark&&!p.removed&&!p.waiting).length;
  return '<a class="tc2-card" href="#teach/classroom-'+c.id+'"><span class="tc2-ci">'+ic(SPX_IC[courseOf(c)]||'music')+'</span><b>'+esc(c.name)+'</b><small>'+esc(c.day+' '+hh(c.hour)+' · '+(c.mode&&c.mode!=='onsite'?'Online':c.room))+'</small><span class="tc2-cn">'+(s?'Next '+DAYS[s.day]+' '+s.date.getDate()+' · week '+lpWeek(s)+': '+esc(lpTopic(s)):'No session booked')+'</span><span class="tc2-cf">'+(Lp?lpChip(Lp):'')+(m?'<span class="t3-chip wait">'+ic('pen-line')+m+' to mark</span>':'')+'</span></a>'}).join('')+'</div></div>')}

/* ═══ Instructor: Today = next class + three things + the week ═══ */
teachToday=function(){const up=[0,1,2].flatMap(w=>sessionsOf(w)).filter(s=>T_CLS.includes(s.cls)&&endOf(s)>NOW&&!s.cancelled).sort((a,b)=>startOf(a)-startOf(b)),nx=up[0],tasks=tdTasks().slice(0,3),h=NOW.getHours(),greet=h<12?'Good morning':h<17?'Good afternoon':'Good evening';
 const L=nx?lpGet(nx):null,S=nx?spx(nx.cls):null,days=Math.round((startOf(nx||{date:NOW,hour:0})-NOW)/864e5);
 const week=[0,1,2,3,4,5,6].map(i=>{const d=new Date(NOW);d.setDate(d.getDate()+i);const ss=up.filter(s=>s.date.toDateString()===d.toDateString());return '<div class="td2-day'+(i===0?' today':'')+'"><small>'+(i===0?'Today':DAYS[(d.getDay()+6)%7])+'</small><b>'+d.getDate()+'</b>'+(ss.length?ss.map(s=>'<a href="#teach/classroom-'+s.cls.id+'" class="td2-s">'+hh(s.hour)+' '+esc(s.cls.name.split(' · ')[0])+'</a>').join(''):'<span class="td2-free">Free</span>')+'</div>'}).join('');
 TP('today',['Today'],greet+', '+ME_T.first,'<p class="tt-date">'+D.fd(NOW)+(nx?' · next class '+(days>=1?'in '+pl(days,'day'):'today'):'')+'</p>'+
  (nx?'<section class="td2-hero"><div class="td2-hl"><small>Next class</small><h2>'+esc(nx.cls.name)+'</h2><p>'+D.fd(nx.date)+' · '+hh(nx.hour)+' · '+esc(nx.cls.mode&&nx.cls.mode!=='onsite'?'Google Meet':nx.room)+'</p><p class="td2-topic">Week '+lpWeek(nx)+' · '+esc(lpTopic(nx))+'</p></div>'+
   '<ul class="td2-ready">'+[[['approved','submitted'].includes(L.st),L.st==='approved'?'Plan approved':L.st==='submitted'?'Plan with the reviewer':'Plan not written'],[S.task.due>startOf(nx)||spxDone(S,S.task)>=S.task.of,'Hand-ins '+spxDone(S,S.task)+' of '+S.task.of],[true,nx.cls.n+' students']].map(x=>'<li class="'+(x[0]?'ok':'no')+'">'+ic(x[0]?'circle-check':'circle-dashed')+esc(x[1])+'</li>').join('')+'</ul>'+
   '<img class="td2-ill" src="assets/draw-'+({Piano:'piano',Guitar:'guitar',Drums:'drums',Voice:'mic',Theory:'metronome'}[courseOf(nx.cls)]||'notes')+'.svg" alt="" aria-hidden="true">'+'<div class="td2-ha">'+(['none','draft','changes'].includes(L.st)?'<a class="u-btn" href="#teach/plan/'+L.sid+'">Write the plan</a>':'')+'<a class="u-btn s" href="#teach/classroom-'+nx.cls.id+'">Open the class</a></div></section>':'')+
  '<div class="td2-grid"><section><div class="td2-sh"><h3>Three things</h3><span>'+tdTasks().length+' in all</span></div>'+(tasks.map(t=>'<a class="td2-t" href="'+t.go+'"><span class="td2-ti">'+ic(t.i)+'</span><span><b>'+esc(t.t)+'</b><small>'+esc(t.s)+'</small></span><em>'+(t.late?'Overdue · ':'')+'~'+t.min+' min</em></a>').join('')||'<p class="tc2-ok">'+ic('circle-check')+'All done. Enjoy the evening.</p>')+'</section>'+
  '<section><div class="td2-sh"><h3>This week</h3><a class="lk sm" href="#teach/classes">Timetable</a></div><div class="td2-week">'+week+'</div></section></div>')};

/* routes */
const renderRB=_render;_render=function(){const [a,b,c]=location.hash.slice(1).split('/');
 if(a==='teach'&&b==='classroom')return tcList();
 if(a==='teach'&&b&&b.startsWith('classroom-')){const k=clsById(b.slice(10));if(k)return tcClass(k,c||'overview')}
 if(a==='learn'&&b==='today')return stToday();
 return renderRB()};
document.addEventListener('click',e=>{const t=e.target.closest('[data-tcwk],[data-tcreg],[data-tcmsg]');if(!t)return;e.preventDefault();e.stopImmediatePropagation();const d=t.dataset;
 if(d.tcwk){TC.wk=TC.wk===+d.tcwk?0:+d.tcwk;return keepScroll(render)}
 if(d.tcreg){TC.reg=TC.reg===d.tcreg?null:d.tcreg;return keepScroll(render)}
 if(d.tcmsg){const k=clsById(d.tcmsg);return Modal.open({title:'Message the '+k.name+' families',sub:pl(k.n,'family','families')+' · in Messages, checked before it sends',fields:[{id:'m',l:'Message',type:'textarea',req:1}],submit:'Send',onSave:v=>{const chk=msCheck(v.m,ME_T.name,{});toast(chk?'Held for the office: '+chk.why.toLowerCase():msQuiet()?'Quiet hours · it sends at 07:00':'Sent to '+pl(k.n,'family','families'))}})}},true);

/* ═══ Student class: a course page (weeks down the page) with the stream beside it ═══ */
const SC={wk:null,tab:'course'};
function scCourse(k){const S=spx(k),plan=planOf(k),me=ME_S.name,open=SC.wk==null?CL_WEEK:SC.wk;
 return '<div class="cp-weeks">'+plan.slice(0,12).map((t,i)=>{const wk=i+1,past=wk<CL_WEEK,now=wk===CL_WEEK,isOpen=open===wk,task=[S.task].concat(S.tasks).find(x=>(x.week||S.week.n)===wk),mine=task&&S.posts.find(p=>p.task===task.id&&p.by===me&&!p.removed),band=past?['Strong','Secure','Working'][wk%3]:null;
  return '<section class="cp-w'+(isOpen?' open':'')+(now?' now':'')+(wk>CL_WEEK?' later':'')+'"><button class="cp-wh" data-scwk="'+wk+'"><span class="cp-n">'+(past?ic('check'):wk)+'</span><span class="cp-t"><b>'+esc(t)+'</b><small>Week '+wk+(now?' · this week':past?' · done':'')+'</small></span>'+(now&&task&&!mine?'<span class="t3-chip wait">'+ic('clipboard-list')+'Due '+D.fd(task.due)+'</span>':mine?'<span class="t3-chip ok">'+ic('check')+(mine.mark?'Marked':'Handed in')+'</span>':band?'<span class="mk-b b'+SPX_BANDS.indexOf(band)+'">'+band+'</span>':'')+ic(isOpen?'chevron-up':'chevron-down')+'</button>'+
   (isOpen?'<div class="cp-wb st"><div><h4>What you’ll learn</h4><ul class="cp-obj">'+lpObjectives(k,t).map((o,j)=>'<li>'+(now&&S.week.mine[j]?ic('circle-check'):ic('circle'))+esc(o)+'</li>').join('')+'</ul></div>'+
    '<div><h4>Materials</h4><a class="cp-file" href="javascript:void 0" data-ptoast="Opens the backing track">'+ic('audio-lines')+'Backing track · '+esc(t)+'</a><a class="cp-file" href="javascript:void 0" data-ptoast="Opens the sheet">'+ic('file-text')+'Practice sheet · week '+wk+'</a>'+(past?'<a class="cp-file" href="javascript:void 0" data-ptoast="Plays the class recording">'+ic('video')+'Class recording</a>':'')+'</div>'+
    (task?'<div class="cp-task"><h4>Task</h4><b>'+esc(task.title)+'</b><small>Due '+D.fd(task.due)+' · only '+esc(k.teacher)+' and your family see your work</small>'+(mine?'<p class="cp-done">'+ic('circle-check')+(mine.mark?'Marked: '+esc(mine.mark.a):'Handed in · '+esc(k.teacher.split(' ').pop())+' will listen')+'</p>':now?'<button class="u-btn" data-cwhand="'+task.id+'">'+ic('upload')+'Hand in</button>':'')+'</div>':'')+'</div>':'')+'</section>'}).join('')+'</div>'}
const spxClassHTML0=spxClassHTML;
spxClassHTML=function(k){if(spxRole()!=='student'||portalOf()==='kids')return spxClassHTML0(k);
 const S=spx(k),nx=nextOf(k),tabs=[['course','Course'],['stream','Stream'],['people','People'],['marks','My marks']];if(!tabs.some(t=>t[0]===SC.tab))SC.tab='course';
 let body;if(SC.tab==='course')body=scCourse(k);else{SPXS.tab=SC.tab;body=classMain(k).body}
 const pinned=S.posts.find(p=>p.pinned&&!p.removed)||S.posts.filter(p=>!p.task&&!p.removed&&msStaff(p.by)).sort((a,b)=>b.at-a.at)[0];
 return '<div class="pg spa-in sc2"><div class="spa-col"><header class="sc2-h"><span class="tcl-ic">'+ic(SPX_IC[courseOf(k)]||'music')+'</span><div><h1>'+esc(k.name)+'</h1><p>'+esc(k.teacher)+' · '+esc(k.day+' '+hh(k.hour))+' · week '+CL_WEEK+' of 12</p></div></header>'+
  '<div class="sc2-prog"><span style="width:'+Math.round((CL_WEEK-1)/12*100)+'%"></span></div>'+
  '<nav class="tc2-tabs">'+tabs.map(t=>'<button class="'+(SC.tab===t[0]?'on':'')+'" data-sctab="'+t[0]+'">'+t[1]+'</button>').join('')+'</nav><div class="spx">'+body+'</div></div>'+
  '<aside class="spa-side"><section class="spa-card"><h3>Next class</h3>'+(nx?'<div class="spa-next"><span class="spa-date"><small>'+DAYS[nx.day]+'</small><b>'+nx.date.getDate()+'</b></span><span><b>'+hh(nx.hour)+' · '+esc(k.mode&&k.mode!=='onsite'?'Online':k.room)+'</b><small>'+esc(nx.away?'Cover teacher · the office will tell you':k.teacher)+'</small></span></div>':'<p class="spmut">Nothing booked</p>')+'</section>'+
  (pinned?'<section class="spa-card"><h3>From '+esc(pinned.by.split(' ').slice(-1)[0]==='office'?'the office':pinned.by)+'</h3><p class="sc2-ann">'+esc(pinned.t||pinned.text||'')+'</p><button class="lk sm" data-sctab="stream">Open the stream</button></section>':'')+'</aside></div>'};
document.addEventListener('click',e=>{const t=e.target.closest('[data-scwk],[data-sctab]');if(!t)return;e.preventDefault();e.stopImmediatePropagation();if(t.dataset.scwk){SC.wk=SC.wk===+t.dataset.scwk?0:+t.dataset.scwk;return keepScroll(render)}SC.tab=t.dataset.sctab;keepScroll(render)},true);

/* ═══ Student Today: one goal, then three cards ═══ */
function stToday(){const n=doNow(),R=routine(),w=PRACT[ME_S.id]||[0,0,0,0,0,0,0],mins=practisedToday(),goal=20,pct=Math.min(1,mins/goal),fb=lastNote(),nx=kidNext(ME_S),k=myCls(),ch=(typeof CHAL!=='undefined'?CHAL[0]:{t:'5-day streak',p:4,of:5,pts:50});
 const C=2*Math.PI*54,days=['S','M','T','W','T','F','S'],done=w.filter(x=>x>0).length;
 const hero='<section class="st2-hero"><div class="st2-ring"><svg viewBox="0 0 128 128"><circle cx="64" cy="64" r="54"/><circle class="on" cx="64" cy="64" r="54" stroke-dasharray="'+(C*pct).toFixed(1)+' '+C.toFixed(1)+'"/></svg><b>'+mins+'</b><small>of '+goal+' min</small></div>'+
  '<div class="st2-hb"><small>'+(n.done?'Today':'Do this now')+'</small><h2>'+esc(n.t)+'</h2><p>'+esc(n.done?n.s:R.filter(r=>r.m).map(r=>r.t+' · '+r.m+' min').join('  →  '))+'</p>'+(n.done?'':'<a class="st2-go" href="#'+n.go+'">'+ic('play')+esc(n.cta)+'</a>')+'</div>'+
  '<img class="st2-ill" src="assets/draw-'+({Piano:'piano',Guitar:'guitar',Drums:'drums',Voice:'mic',Theory:'metronome'}[courseOf(k)]||'notes')+'.svg" alt="" aria-hidden="true">'+'<div class="st2-wk"><small>This week · '+done+' of 5 days</small><div>'+w.map((m,i)=>'<span class="'+(m>0?'on':'')+(i===todayIdx()?' today':'')+'"><i>'+(m>0?ic('check'):'')+'</i><em>'+days[i]+'</em></span>').join('')+'</div><span class="st2-pts">'+ic('star')+SPTS.pts+' points</span></div></section>';
 const cards='<div class="st2-cards">'+
  (nx?'<a class="st2-c" href="#learn/classroom-'+k.id+'"><small>'+ic('calendar')+'Next class</small><h3>'+esc(k.name)+'</h3><p class="st2-big">'+DAYS[nx.day]+' '+nx.date.getDate()+' · '+hh(nx.hour)+'</p><p>'+esc(nx.room)+' · week '+lpWeek(nx)+': '+esc(lpTopic(nx))+'</p>'+(nx.away?'<p class="st2-note">'+ic('info')+'A cover teacher will take this one.</p>':'')+'</a>':'')+
  (fb?'<a class="st2-c q" href="#learn/progress"><small>'+ic('message-circle')+'From '+esc(k.teacher)+'</small><blockquote>“'+esc(fb.fb)+'”</blockquote><p>'+esc(fb.t)+' · '+esc(BANDS?BANDS[fb.band]||'Strong':'Strong')+'</p></a>':'')+
  '<a class="st2-c ch" href="#learn/challenges"><small>'+ic('trophy')+'Challenge</small><h3>'+esc(ch.t)+'</h3><div class="st2-bar"><i style="width:'+Math.round(ch.p/ch.of*100)+'%"></i></div><p>'+ch.p+' of '+ch.of+' · +'+ch.pts+' points when you finish</p></a></div>';
 shell('today',['Today'],'<div class="pg st2"><header class="st2-h"><small>'+D.fd(NOW)+'</small><h1>Hi, '+esc(ME_S.name.split(' ')[0])+'</h1></header>'+hero+cards+'</div>')}
