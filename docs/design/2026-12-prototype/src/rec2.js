/* ── Recitals for teachers, students and families. One page, shaped by who is looking:
   the next event up top with what it means for you, the running order with real times, rehearsals,
   a getting-ready list, then what's coming later (with proposals for teachers). ── */
const RECS={tickets:{},ready:{},self:{},proposed:{}};
const recMine=()=>{const k=portalOf();if(k==='learn')return [ME_S.name];if(k==='parent')return PKIDS.map(x=>x.name);if(k==='teach'){const names=new Set(T_CLS.flatMap(c=>rosterOf(c).map(r=>r.name)));return [...names]}return []};
const recClassMine=o=>portalOf()==='teach'&&T_CLS.some(c=>c.name===o[1]);
function recTimes(r){let t=new Date(r.date);t.setHours(r.time,0,0,0);return r.order.map(o=>{const at=new Date(t);t=new Date(+t+(o[3]+1)*6e4);return at})}
const recHM=d=>String(d.getHours()).padStart(2,'0')+':'+String(d.getMinutes()).padStart(2,'0');
function recitalsPage(){const kind=portalOf(),mine=recMine(),r=RECITALS.filter(x=>x.date>NOW).sort((a,b)=>a.date-b.date)[0],later=RECITALS.filter(x=>x!==r&&x.date>NOW).sort((a,b)=>a.date-b.date);
 const times=recTimes(r),isMine=o=>mine.includes(o[0])||recClassMine(o),me=r.order.map((o,i)=>[o,i]).filter(x=>isMine(x[0]));
 const days=Math.round((r.date-NOW)/864e5),end=times.length?new Date(+times[times.length-1]+(r.order[r.order.length-1][3])*6e4):null;
 const tk=RECS.tickets[r.id]||0;
 /* hero: what this event means for you */
 let mineLine='';
 if(kind==='learn')mineLine=me.length?'You’re playing <b>'+esc(me[0][0][2])+'</b> · '+ordinal(me[0][1]+1)+' of '+r.order.length+' · about '+recHM(times[me[0][1]]):'You’re not in this programme. Come and cheer.';
 if(kind==='parent')mineLine=me.length?me.map(x=>'<b>'+esc(x[0][0].split(' ')[0])+'</b> plays '+esc(x[0][2])+' at about '+recHM(times[x[1]])).join('<br>'):'Your children aren’t in this programme.';
 if(kind==='teach')mineLine=me.length?pl(me.length,'of your students','of your students')+' in the programme':'None of your students are in this programme.';
 const hero='<section class="rc-hero"><span class="rc-date"><small>'+r.date.toLocaleDateString('en-GB',{month:'short'})+'</small><b>'+r.date.getDate()+'</b><em>'+DAYS[(r.date.getDay()+6)%7]+'</em></span>'+
  '<div class="rc-hb"><small>'+(days<=0?'Today':days===1?'Tomorrow':'In '+days+' days')+'</small><h2>'+esc(r.name)+'</h2><p>'+hh(r.time)+(end?'–'+recHM(end):'')+' · '+esc(r.venue)+' · doors 14:30</p><p class="rc-me">'+mineLine+'</p></div>'+
  '<div class="rc-ha">'+(kind==='parent'?(tk?'<span class="rc-tk">'+ic('ticket')+pl(tk,'ticket')+'</span><button class="spill s" data-rctk="'+r.id+'">Change</button>':'<button class="spill" data-rctk="'+r.id+'">'+ic('ticket')+'Get tickets · '+naira(r.price)+'</button>'):'')+
   '<button class="spill s" data-rccal="'+r.id+'">'+ic('calendar-plus')+'Add to calendar</button></div>'+
  (kind!=='learn'?'<div class="rc-seats"><span><i style="width:'+Math.round(r.sold/r.seats*100)+'%"></i></span><small>'+(r.seats-r.sold)+' of '+r.seats+' seats left</small></div>':'')+'</section>';
 /* running order */
 const prog='<section class="rc-sec"><h2>Running order<small>'+pl(r.order.length,'item')+' · about '+(end?Math.round((end-times[0])/6e4):0)+' minutes</small></h2>'+
  r.order.map((o,i)=>{const m=isMine(o),ens=/ensemble/i.test(o[0]);return '<div class="rc-row'+(m?' me':'')+'"><span class="rc-t">'+recHM(times[i])+'</span><span class="rc-n">'+(ens?ic('users'):avS(o[0]))+'</span><span class="rc-b"><b>'+esc(o[0])+'</b><small>'+esc(o[2])+' · '+esc(o[1])+' · '+o[3]+' min</small></span>'+
   (m&&kind==='teach'&&!ens?recReady(r,o):m?'<span class="rc-you">'+(kind==='learn'?'You':kind==='parent'?esc(o[0].split(' ')[0]):'Yours')+'</span>':'')+'</div>'}).join('')+
  '<p class="spmut">Times are a guide. Performers wait in Room 3 two items before their turn.</p></section>';
 /* rehearsals */
 const reh='<section class="rc-sec"><h2>Rehearsals</h2>'+(r.rehearsals.length?r.rehearsals.map(x=>'<div class="rc-row"><span class="rc-t">'+hh(x[1])+'</span><span class="rc-n"><span class="rc-mini"><small>'+x[0].toLocaleDateString('en-GB',{month:'short'})+'</small><b>'+x[0].getDate()+'</b></span></span><span class="rc-b"><b>'+esc(x[3])+'</b><small>'+DAYS[(x[0].getDay()+6)%7]+' · '+esc(x[2])+'</small></span></div>').join(''):'<p class="spmut">None booked yet.</p>')+'</section>';
 /* getting ready, by role */
 const ready=kind==='teach'?[['Confirm each student is ready','Set Ready or Needs work in the running order. The lead sees it.',me.filter(x=>!/ensemble/i.test(x[0][0])).every(x=>RECS.ready[r.id+x[0][0]])],['Send the accompaniment track','Families get it with the rehearsal reminder.',false],['Check the clash',r.clash||'No clashes.',!r.clash]]:
  kind==='learn'?[['Play it from memory, three times in a row','Tick when you can.',RECS.self.mem],['Record a run-through','Your teacher listens before the dress rehearsal.',RECS.self.rec],['Plan what to wear','Smart, comfortable, shoes you can pedal in.',RECS.self.wear]]:
  [['Tickets',tk?pl(tk,'ticket')+' · in your email':'Each family can bring up to 4 guests.',!!tk],['Photo and video consent','Only children with consent appear in the academy’s photos.',true],['Arrival','Performers by 14:15 at the side door, guests from 14:30.',false]];
 const prep='<section class="rc-sec"><h2>Getting ready</h2>'+ready.map((x,i)=>'<div class="rc-chk'+(x[2]?' on':'')+'">'+(kind==='learn'?'<button class="spchk'+(x[2]?' on':'')+'" data-rcself="'+['mem','rec','wear'][i]+'" aria-pressed="'+!!x[2]+'">'+(x[2]?ic('check'):'')+'</button>':'<span class="spchk'+(x[2]?' on':'')+'">'+(x[2]?ic('check'):'')+'</span>')+'<span><b>'+esc(x[0])+'</b><small>'+esc(x[1])+'</small></span></div>').join('')+'</section>';
 /* later */
 const lat='<section class="rc-sec"><h2>Later this year</h2>'+later.map(x=>{const props=PROPOSALS.filter(p=>p.rc===x.id&&(kind!=='teach'||p.by===ME_T.name));
  return '<div class="rc-later"><span class="rc-mini"><small>'+x.date.toLocaleDateString('en-GB',{month:'short'})+'</small><b>'+x.date.getDate()+'</b></span><span class="rc-b"><b>'+esc(x.name)+'</b><small>'+hh(x.time)+' · '+esc(x.venue)+' · '+esc(x.pieces||x.entries||'')+'</small>'+
   (kind==='teach'&&props.length?'<span class="rc-props">'+props.map(p=>'<span class="t3-chip '+(p.st==='accepted'?'ok':'wait')+'">'+esc(p.stu)+' · '+(p.st==='accepted'?'accepted':'proposed')+'</span>').join('')+'</span>':'')+
   (kind!=='teach'&&x.order.some(o=>mine.includes(o[0]))?'<span class="rc-props"><span class="t3-chip ok">'+esc(x.order.find(o=>mine.includes(o[0]))[0].split(' ')[0])+' is entered</span></span>':'')+'</span>'+
   (kind==='teach'&&x.status==='planning'?'<button class="spill s" data-rcprop="'+x.id+'">Propose a student</button>':'')+'</div>'}).join('')+'</section>';
 const clash=kind==='teach'&&r.clash?'<div class="rc-warn">'+ic('triangle-alert')+'<span><b>Clash</b> '+esc(r.clash)+'</span></div>':'';
 shell('recitals',['Recitals'],'<div class="pg rcp">'+head('Recitals','')+hero+clash+'<div class="rc-grid"><div>'+prog+'</div><div>'+prep+reh+lat+'</div></div></div>')}
const ordinal=n=>n+(['th','st','nd','rd'][(n%100-20)%10]||['th','st','nd','rd'][n%100]||'th');
function recReady(r,o){const v=RECS.ready[r.id+o[0]];return '<span class="rc-rd"><button class="'+(v==='ready'?'on ok':'')+'" data-rcready="'+r.id+'|'+o[0]+'|ready">Ready</button><button class="'+(v==='work'?'on wait':'')+'" data-rcready="'+r.id+'|'+o[0]+'|work">Needs work</button></span>'}
const renderRC2=_render;_render=function(){const [a,b]=location.hash.slice(1).split('/');if(['teach','learn','parent'].includes(a)&&b==='recitals')return recitalsPage();return renderRC2()};
document.addEventListener('click',e=>{const t=e.target.closest('[data-rctk],[data-rccal],[data-rcself],[data-rcready],[data-rcprop]');if(!t)return;e.preventDefault();e.stopImmediatePropagation();const d=t.dataset;
 if(d.rccal)return toast('Added · the rehearsals too');
 if(d.rcself){RECS.self[d.rcself]=!RECS.self[d.rcself];return keepScroll(render)}
 if(d.rcready){const [id,n,v]=d.rcready.split('|');RECS.ready[id+n]=RECS.ready[id+n]===v?null:v;keepScroll(render);return toast(v==='ready'?n.split(' ')[0]+' marked ready · the lead sees it':n.split(' ')[0]+' needs work · the lead may move them later in the order')}
 if(d.rctk){const r=RECITALS.find(x=>x.id===d.rctk);return Modal.open({title:'Tickets · '+r.name,sub:D.fd(r.date)+' · '+hh(r.time)+' · '+r.venue,intro:'Performers don’t need a ticket. Up to 4 guests per family.',fields:[{id:'n',l:'Guests',type:'select',req:1,v:String(RECS.tickets[r.id]||2),opts:[['1','1 · '+naira(r.price)],['2','2 · '+naira(r.price*2)],['3','3 · '+naira(r.price*3)],['4','4 · '+naira(r.price*4)]]}],submit:'Pay with Paystack',onSave:v=>{const was=RECS.tickets[r.id]||0;RECS.tickets[r.id]=+v.n;r.sold+=+v.n-was;keepScroll(render);toast(pl(+v.n,'ticket')+' · sent to your email')}})}
 if(d.rcprop){const r=RECITALS.find(x=>x.id===d.rcprop),names=[...new Set(T_CLS.flatMap(c=>rosterOf(c).map(x=>x.name+'|'+c.name)))];
  return Modal.open({title:'Propose a student',sub:r.name+' · '+esc(r.pieces||''),fields:[{id:'s',l:'Student',type:'select',req:1,opts:names.map(n=>[n,n.split('|')[0]+' · '+n.split('|')[1]])},{id:'p',l:'Piece',req:1,ph:'e.g. Clementi Sonatina op. 36 no. 3'},{id:'m',l:'Minutes',type:'select',req:1,v:'4',half:1,opts:['2','3','4','5','6']}],submit:'Send to '+r.lead,
   onSave:v=>{PROPOSALS.push({id:'rp'+Date.now(),rc:r.id,stu:v.s.split('|')[0],piece:v.p,by:ME_T.name,min:+v.m,st:'proposed'});keepScroll(render);toast('Proposed · '+r.lead+' decides the programme')}})}},true);
