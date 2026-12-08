/* ── Instructor timetable: a smart agenda. What needs a look first, then the next two weeks day by day, each session
   carrying what matters for it (topic, hand-ins, cover, clashes, the register), with the right action on the row.
   "Past" shows the last two weeks with register status. ── */
const TT3={view:'next'};
const ttRel=d=>{const h=Math.round((d-NOW)/36e5);if(h<0){const a=-h;return a<24?a+' h ago':Math.round(a/24)+' d ago'}if(h<1)return 'now';if(h<24)return 'in '+h+' h';const dd=Math.round(h/24);return dd===1?'tomorrow':'in '+dd+' days'};
const ttTopic=s=>{const p=planOf(s.cls);return p[CL_WEEK-1+s.w]||null};
const ttOnline=s=>s.cls.mode&&s.cls.mode!=='onsite';
function ttSessions(range){const ws=range==='past'?[-2,-1,0]:[0,1,2];return ws.flatMap(w=>sessionsOf(w)).filter(s=>T_CLS.includes(s.cls)&&(range==='past'?endOf(s)<=NOW&&startOf(s)>=new Date(NOW-14*864e5):endOf(s)>NOW&&startOf(s)<=new Date(+NOW+14*864e5))).sort((a,b)=>startOf(a)-startOf(b))}
function ttChips(s,first){const out=[],S=spx(s.cls);
 if(s.cancelled)out.push(['bad','x','Cancelled · '+s.cancelled]);
 if(s.away)out.push(['bad','user-x','You’re away · the office is arranging cover']);
 if(s.cover)out.push(['wait','user-round','Covered by '+s.teacher]);
 problems(s).filter(p=>!/away/.test(p[1])).forEach(p=>out.push([p[0],'triangle-alert',p[1]]));
 const rq=RESCHED.find(r=>r.s===s.id);if(rq)out.push(['wait','clock','Change asked · waiting for the office']);
 if(s.moved)out.push(['info','calendar-clock','Moved this week']);
 if(first&&S.task.due>NOW&&S.task.due<startOf(s)){const d=spxDone(S,S.task);out.push([d<S.task.of/2?'wait':'ok','inbox','Hand-ins due '+D.fd(S.task.due)+' · '+d+' of '+S.task.of+' in'])}
 if(first&&S.held.length)out.push(['wait','shield','Waiting in the class · '+S.held.length]);
 return out}
function ttNeeds(){const out=[];const up=ttSessions('next'),past=ttSessions('past');
 up.filter(s=>s.away).forEach(s=>out.push(['user-x','You’re away for '+s.cls.name+' · '+DAYS[s.day]+' '+s.date.getDate(),'The office is finding cover. Leave a note for whoever takes it.',['Leave a note','note|'+sid(s)]]));
 up.forEach(s=>problems(s).filter(p=>!/away/.test(p[1])).forEach(p=>out.push(['triangle-alert',s.cls.name+' · '+DAYS[s.day]+' '+s.date.getDate(),p[1],['Ask for a change','chg|'+sid(s)]])));
 past.filter(s=>!s.cancelled&&!RG[s.id]).slice(0,3).forEach(s=>out.push(['clipboard-check','Register not taken · '+s.cls.name,DAYS[s.day]+' '+s.date.getDate()+' '+hh(s.hour)+'. Families see this on their attendance.',['Take it','#teach/register/'+sid(s)]]));
 T_CLS.forEach(c=>{const low=rosterOf(c).filter(r=>r.stu&&r.stu.att!=null&&r.stu.att<75);if(low.length)out.push(['trending-down',c.name+' · '+pl(low.length,'student')+' under 75%',low.map(r=>r.name.split(' ')[0]).join(', ')+'. A word at the next class often helps.',['See them','#teach/classroom-'+c.id]])});
 T_CLS.forEach(c=>{const S=spx(c),m=S.posts.filter(p=>p.task&&!p.mark&&!p.removed&&!p.waiting).length;if(m)out.push(['pen-line',c.name+' · '+pl(m,'hand-in')+' to mark','Marked work before the next class lets you use it in the lesson.',['Mark','#teach/classroom-'+c.id]])});
 return out}
tClasses=function(){const view=TT3.view,list=ttSessions(view),next=view==='next'?list.find(s=>!s.cancelled):null;
 const hrs=list.filter(s=>!s.cancelled).reduce((a,s)=>a+s.cls.dur,0),stu=new Set(list.flatMap(s=>rosterOf(s.cls).map(r=>r.name))).size;
 const needs=view==='next'?ttNeeds():[];
 const byDay={};list.forEach(s=>{const k=s.date.toDateString();(byDay[k]=byDay[k]||[]).push(s)});
 const seen={};
 const row=s=>{const first=!seen[s.cls.id];seen[s.cls.id]=1;const c=s.cls,online=ttOnline(s),isNext=next===s,live=startOf(s)<=NOW&&endOf(s)>NOW,chips=view==='next'?ttChips(s,first):[],topic=ttTopic(s);
  let reg='';if(view==='past'&&!s.cancelled){seedReg(s);const r=RG[s.id];if(r){const v=Object.values(r),p=v.filter(x=>x==='present'||x==='late').length;reg='<span class="t3-reg ok">'+ic('circle-check')+p+' of '+v.length+' here</span>'}else reg='<span class="t3-reg bad">'+ic('circle-alert')+'Register not taken</span>'}
  const act=s.cancelled?'':view==='past'?(RG[s.id]?'<a class="spill s" href="#teach/register/'+sid(s)+'">Register</a>':'<a class="spill" href="#teach/register/'+sid(s)+'">Take register</a>'):live||startOf(s)-NOW<=15*6e4?(online?'<button class="spill" data-spmeet>'+ic('video')+'Join</button>':'<a class="spill" href="#teach/register/'+sid(s)+'">Take register</a>'):'<a class="spill s" href="#teach/classroom-'+c.id+'">Open class</a>';
  return '<div class="t3-s'+(s.cancelled?' off':'')+(isNext?' next':'')+'"><span class="t3-t"><b>'+hh(s.hour)+'</b><small>'+hh(s.hour+c.dur)+'</small></span>'+
   '<span class="t3-b"><span class="t3-n"><a href="#teach/classroom-'+c.id+'">'+esc(c.name)+'</a>'+(isNext?'<em>Next · '+ttRel(startOf(s))+'</em>':live?'<em class="live">Now</em>':'')+'</span>'+
   '<small>'+ic(online?'video':'map-pin')+esc(online?'Online · Google Meet':s.room)+' · '+c.n+' of '+c.cap+(topic?' · Week '+(CL_WEEK+s.w)+': '+esc(topic):'')+'</small>'+
   (chips.length?'<span class="t3-c">'+chips.map(x=>'<span class="t3-chip '+x[0]+'">'+ic(x[1])+esc(x[2])+'</span>').join('')+'</span>':'')+reg+'</span>'+
   '<span class="t3-a">'+act+(s.cancelled||view==='past'?'':'<button class="ap-btn sm" data-t3menu="'+sid(s)+'" aria-label="More for '+esc(c.name)+'">'+ic('ellipsis')+'</button>')+'</span></div>'};
 const days=Object.keys(byDay).map(k=>{const d=new Date(k),ss=byDay[k],today=d.toDateString()===NOW.toDateString();
  return '<section class="t3-day"><h2>'+(today?'Today':d.toLocaleDateString('en-GB',{weekday:'long'}))+'<small>'+d.getDate()+' '+d.toLocaleDateString('en-GB',{month:'long'})+(today?'':' · '+ttRel(new Date(d.setHours(9))))+'</small></h2>'+ss.map(row).join('')+'</section>'}).join('');
 const wk=[0,1,2,3,4,5,6].map(i=>{const d=new Date(NOW);d.setDate(d.getDate()+i);const h=list.filter(s=>!s.cancelled&&s.date.toDateString()===d.toDateString()).reduce((a,s)=>a+s.cls.dur,0);return [d,h]}),mx=Math.max(1,...wk.map(x=>x[1]));
 const free=T_CLS.filter(c=>c.n<c.cap);
 const side='<aside class="t3-side">'+(view==='next'?'<section class="spa-card"><h3>Next 7 days</h3><div class="t3-bars">'+wk.map(x=>'<span title="'+x[1]+' h"><i style="height:'+Math.max(4,x[1]/mx*56)+'px"'+(x[1]?'':' class="z"')+'></i><small>'+DAYS[(x[0].getDay()+6)%7].slice(0,1)+'</small></span>').join('')+'</div></section>':'')+
  '<section class="spa-card"><h3>Free places</h3>'+(free.length?free.map(c=>'<div class="t3-free"><span>'+esc(c.name)+'</span><b>'+(c.cap-c.n)+'</b></div>').join('')+'<p class="spmut">The office offers these for make-ups first.</p>':'<p class="spmut">Every class is full.</p>')+'</section>'+
  '<section class="spa-card"><h3>Your hours</h3><p class="spmut">Change when you can teach in Availability. The office plans cover from it.</p><a class="lk sm" href="#teach/availability">Availability</a></section></aside>';
 const inner='<p class="t3-sum">'+(view==='next'?'Next 14 days':'Last 14 days')+' · '+pl(list.filter(s=>!s.cancelled).length,'session')+' · '+hrs+' hours · '+pl(stu,'student')+'</p>'+
  '<div class="spa-seg"><button class="'+(view==='next'?'on':'')+'" data-t3view="next">Coming up</button><button class="'+(view==='past'?'on':'')+'" data-t3view="past">Past</button></div>'+
  '<div class="t3"><div class="t3-main">'+(needs.length?'<section class="t3-needs"><h2>Needs a look<small>'+needs.length+'</small></h2>'+needs.slice(0,5).map(n=>'<div class="t3-nd"><span class="t3-ni">'+ic(n[0])+'</span><span><b>'+esc(n[1])+'</b><small>'+esc(n[2])+'</small></span>'+(n[3][1].startsWith('#')?'<a class="spill s" href="'+n[3][1]+'">'+n[3][0]+'</a>':'<button class="spill s" data-t3do="'+n[3][1]+'">'+n[3][0]+'</button>')+'</div>').join('')+'</section>':'')+
  (days||'<div class="u-empty"><p>Nothing in these two weeks.</p></div>')+'</div>'+side+'</div>';
 TP('classes',['Timetable'],'Timetable',inner,'<button class="u-btn s" data-t3cal>'+ic('calendar-plus')+'Add to my calendar</button>')};
document.addEventListener('click',e=>{const t=e.target.closest('[data-t3view],[data-t3menu],[data-t3do],[data-t3cal]');if(!t)return;e.preventDefault();e.stopImmediatePropagation();const d=t.dataset;
 if(d.t3view){TT3.view=d.t3view;return keepScroll(render)}
 if(t.hasAttribute('data-t3cal'))return toast('Your timetable is in your phone’s calendar · it updates when a session moves');
 const ask=id=>{const b=document.createElement('button');b.setAttribute('data-tresched',id);document.body.appendChild(b);b.click();b.remove()};
 if(d.t3do){const [k,id]=d.t3do.split('|');if(k==='chg')return ask(id);if(k==='note'){const s=sessFind(id);return Modal.open({title:'A note for cover',sub:s.cls.name+' · '+DAYS[s.day]+' '+D.fd(s.date),fields:[{id:'n',l:'Where the class is up to',type:'textarea',req:1,v:'Week '+(CL_WEEK+s.w)+': '+(ttTopic(s)||'')+'. '},{id:'w',l:'Anyone to watch out for',ph:'Optional'}],submit:'Save the note',onSave:()=>toast('Saved · whoever covers sees it on their register')})}}
 if(d.t3menu){const s=sessFind(d.t3menu),online=ttOnline(s);return Dd.open(t,{items:[{id:'open',label:'Open the class',icon:'school'},{id:'reg',label:'Register',icon:'clipboard-check'},online?{id:'meet',label:'Copy the Meet link',icon:'link'}:null,{id:'msg',label:'Message the families',icon:'message-square'},{id:'chg',label:'Ask to move or cover',icon:'calendar-clock'}].filter(Boolean),onPick:id=>setTimeout(()=>{if(id==='open')location.hash='teach/classroom-'+s.cls.id;else if(id==='reg')location.hash='teach/register/'+sid(s);else if(id==='meet')toast('Meet link copied');else if(id==='msg')Modal.open({title:'Message the families',sub:s.cls.name+' · '+pl(s.cls.n,'family'),fields:[{id:'m',l:'Message',type:'textarea',req:1,v:'Hello, a note about '+DAYS[s.day]+'’s class: '}],submit:'Send',onSave:()=>toast('Sent by email and WhatsApp')});else ask(sid(s))},0)})}},true);
