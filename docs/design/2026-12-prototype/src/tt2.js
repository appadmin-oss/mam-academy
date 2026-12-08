/* ── Timetable week view in the style of Claude Meetings' calendar:
   day name over the date (today in a filled circle), hour labels down the left, hairline grid,
   sessions as soft rounded blocks with a small chip. Past sessions are filled; upcoming ones are outlined. ── */
const TT_ROW=76;
function ttCal(list,sel){
 if(TT.view==='day')return ttDayCal(list,sel);
 const days=[0,1,2,3,4,5,6],hrs=list.length?[Math.min(8,...list.map(x=>x.hour)),Math.max(19,...list.map(x=>x.hour+(x.cls.dur||1)))]:[8,19];
 const h0=hrs[0],h1=hrs[1],rows=h1-h0;
 const col=d=>{const ds=list.filter(x=>x.day===d).sort((a,b)=>a.hour-b.hour||a.cls.name.localeCompare(b.cls.name));
  /* side-by-side when sessions overlap */
  const out=[];ds.forEach(x=>{const e=x.hour+(x.cls.dur||1),grp=ds.filter(y=>y.hour<e&&y.hour+(y.cls.dur||1)>x.hour);const used=out.filter(o=>grp.includes(o.x)).map(o=>o.i);let i=0;while(used.includes(i))i++;out.push({x,i,n:Math.max(grp.length,1)})});
  return out.map(({x,i,n})=>{const p=problems(x),bad=p.some(q=>q[0]==='bad'),past=endOf(x)<=NOW,r=RG[x.id],here=r?Object.values(r).filter(v=>v==='present'||v==='late').length:0,onl=x.cls.mode!=='onsite';
   const chip=x.cancelled?'':past?(r?'<span class="tc-chip">'+ic('clipboard-check')+'Register · '+here+'/'+Object.keys(r).length+'</span>':'<span class="tc-chip bad">'+ic('clipboard-x')+'No scans</span>'):onl?'<span class="tc-chip">'+ic('video')+'Google Meet</span>':x.cover?'<span class="tc-chip">'+ic('repeat')+'Cover</span>':'';
   const sub=TT.by==='room'?x.room+' · '+x.teacher.replace(/^(Mrs|Mr|Ms) /,''):x.teacher.replace(/^(Mrs|Mr|Ms) /,'')+' · '+x.room;
   return '<button class="tc-ev'+(past?' past':' up')+(x.cancelled?' off':bad?' bad':p.length?' wait':'')+(sel===x.id?' on':'')+'" data-tts="'+x.id+'" style="top:'+((x.hour-h0)*TT_ROW+2)+'px;height:'+((x.cls.dur||1)*TT_ROW-5)+'px;left:calc('+(i/n*100)+'% + 4px);width:calc('+(100/n)+'% - 8px)" title="'+esc(x.cls.name+' · '+hh(x.hour)+' · '+sub)+'"><b>'+esc(x.cls.name)+'</b><small>'+hh(x.hour)+' · '+esc(sub)+'</small>'+chip+'</button>'}).join('')};
 const isToday=d=>dayDate(TT.w,d).toDateString()===NOW.toDateString();
 const nowTop=(NOW.getHours()+NOW.getMinutes()/60-h0)*TT_ROW;
 return '<div class="tc" role="grid" aria-label="Week" style="--tc-days:'+days.length+'">'+ttBar()+
  '<div class="tc-head"><span></span>'+days.map(d=>{const dt=dayDate(TT.w,d),show=RECITALS[0].date.toDateString()===dt.toDateString();return '<span class="tc-d'+(isToday(d)?' today':'')+'"><small>'+DAYS[d]+'</small><b>'+dt.getDate()+'</b>'+(show?'<em>Showcase '+hh(RECITALS[0].time)+'</em>':'')+'</span>'}).join('')+'</div>'+
  '<div class="tc-body" style="height:'+(rows*TT_ROW)+'px"><div class="tc-hrs">'+Array.from({length:rows},(_,k)=>'<span style="top:'+(k*TT_ROW)+'px">'+(k&&!(TT.w===0&&Math.abs((h0+k)-(NOW.getHours()+NOW.getMinutes()/60))<.3)?hh(h0+k):'')+'</span>').join('')+(TT.w===0&&nowTop>0&&nowTop<rows*TT_ROW?'<em class="tc-nowt" style="top:'+nowTop+'px">'+NOW.toTimeString().slice(0,5)+'</em>':'')+'</div>'+(TT.w===0&&nowTop>0&&nowTop<rows*TT_ROW?'<span class="tc-nowall" style="top:'+nowTop+'px"></span>':'')+
  days.map(d=>'<div class="tc-col'+(isToday(d)?' today':'')+'">'+Array.from({length:rows},(_,k)=>'<i style="top:'+(k*TT_ROW)+'px"></i>').join('')+col(d)+(isToday(d)&&nowTop>0&&nowTop<rows*TT_ROW?'<span class="tc-now" style="top:'+nowTop+'px"></span>':'')+'</div>').join('')+
  '</div></div>'}
TT.view='week';TT.day=(NOW.getDay()+6)%7;TT.empty=false;
const tcMon=d=>d.toLocaleDateString('en-GB',{month:'short'});
function ttBar(){const a=dayDate(TT.w,0),b=dayDate(TT.w,6),d=dayDate(TT.w,TT.day),onToday=TT.w===0&&(TT.view==='week'||TT.day===(NOW.getDay()+6)%7);
 const title=TT.view==='day'?d.toLocaleDateString('en-GB',{weekday:'long',day:'numeric',month:'long'}):(a.getMonth()===b.getMonth()?a.getDate()+' – '+b.getDate()+' '+tcMon(b):a.getDate()+' '+tcMon(a)+' – '+b.getDate()+' '+tcMon(b))+' '+b.getFullYear();
 return '<div class="tc-bar"><button class="tc-ib" data-tcn="-1" aria-label="Previous '+TT.view+'">'+ic('chevron-left')+'</button><button class="tc-ib" data-tcn="1" aria-label="Next '+TT.view+'">'+ic('chevron-right')+'</button><b>'+title+'</b>'+
  '<span class="sp"></span><div class="tc-seg" role="group" aria-label="View">'+[['day','Day'],['week','Week']].map(v=>'<button data-tcv="'+v[0]+'" aria-pressed="'+(TT.view===v[0])+'">'+v[1]+'</button>').join('')+'</div>'+
  (onToday?'':'<button class="tc-tb" data-tctoday>Today</button>')+(CAL.on?'<button class="tc-tb'+(CAL.show?' on':'')+'" data-tccal aria-pressed="'+CAL.show+'" title="Show or hide your own calendar">'+ic('calendar-check')+'<span class="tcl">My calendar</span></button>':'<button class="tc-tb" data-tcconnect>'+ic('calendar-plus')+'<span class="tcl">Connect calendar</span></button>')+
  '<span class="tc-pk"><button class="tc-ib'+(TT.pick?' on':'')+'" data-tcpick aria-haspopup="dialog" aria-expanded="'+!!TT.pick+'" title="Pick a date" aria-label="Pick a date">'+ic('calendar')+'</button>'+(TT.pick?tcPicker():'')+'</span>'+
  '<button class="tc-ib" data-ddo="ttset" aria-haspopup="menu" aria-expanded="false" title="Calendar settings" aria-label="Calendar settings">'+ic('settings')+'</button></div>'}
/* day view: one column per room (or teacher) */
function ttDayCal(list,sel){const ds=list.filter(x=>x.day===TT.day),key=x=>TT.by==='room'?x.room:x.teacher,lanes=[...new Set(ds.map(key))].sort();
 const h0=ds.length?Math.min(8,...ds.map(x=>x.hour)):8,h1=ds.length?Math.max(19,...ds.map(x=>x.hour+(x.cls.dur||1))):19,rows=h1-h0,today=dayDate(TT.w,TT.day).toDateString()===NOW.toDateString(),nowTop=(NOW.getHours()+NOW.getMinutes()/60-h0)*TT_ROW;
 const ev=x=>{const p=problems(x),bad=p.some(q=>q[0]==='bad'),past=endOf(x)<=NOW;
  const ov=ds.filter(y=>key(y)===key(x)&&y.hour<x.hour+(x.cls.dur||1)&&y.hour+(y.cls.dur||1)>x.hour),i=ov.indexOf(x),n=ov.length;
  return '<button class="tc-ev'+(past?' past':' up')+(x.cancelled?' off':bad?' bad':p.length?' wait':'')+(sel===x.id?' on':'')+'" data-tts="'+x.id+'" style="top:'+((x.hour-h0)*TT_ROW+2)+'px;height:'+((x.cls.dur||1)*TT_ROW-5)+'px;left:calc('+(i/n*100)+'% + 4px);width:calc('+(100/n)+'% - 8px)"><b>'+esc(x.cls.name)+'</b><small>'+hh(x.hour)+'–'+hh(x.hour+(x.cls.dur||1))+' · '+esc(TT.by==='room'?x.teacher:x.room)+' · '+x.cls.n+'/'+x.cls.cap+'</small></button>'};
 return '<div class="tc day" role="grid" aria-label="Day" style="--tc-days:'+Math.max(1,lanes.length)+'">'+ttBar()+
  '<div class="tc-head"><span></span>'+(lanes.length?lanes.map(l=>'<span class="tc-d lane"><small>'+(TT.by==='room'?'Room':'Teacher')+'</small><b>'+esc(l.replace(/^(Mrs|Mr|Ms) /,''))+'</b></span>').join(''):'<span class="tc-d lane"><b>No classes</b></span>')+'</div>'+
  '<div class="tc-body" style="height:'+(rows*TT_ROW)+'px"><div class="tc-hrs">'+Array.from({length:rows},(_,k)=>'<span style="top:'+(k*TT_ROW)+'px">'+(k&&!(today&&Math.abs((h0+k)-(NOW.getHours()+NOW.getMinutes()/60))<.3)?hh(h0+k):'')+'</span>').join('')+(today&&nowTop>0&&nowTop<rows*TT_ROW?'<em class="tc-nowt" style="top:'+nowTop+'px">'+NOW.toTimeString().slice(0,5)+'</em>':'')+'</div>'+
  (lanes.length?lanes:['']).map(l=>'<div class="tc-col'+(today?' today':'')+'">'+Array.from({length:rows},(_,k)=>'<i style="top:'+(k*TT_ROW)+'px"></i>').join('')+ds.filter(x=>key(x)===l).map(ev).join('')+(today&&nowTop>0&&nowTop<rows*TT_ROW?'<span class="tc-now" style="top:'+nowTop+'px"></span>':'')+'</div>').join('')+
  '</div>'+(lanes.length?'':'<p class="tc-empty">No classes on '+DAYS[TT.day]+'. Use the arrows to move a day.</p>')+'</div>'}
MENUS.ttset=()=>({title:'Calendar',width:280,selected:['c:'+TT.centre,'b:'+TT.by].concat(TT.empty?['empty']:[]),items:[
  {id:'c:Lagos main',label:'Lagos main',desc:'Centre',icon:'building-2'},{id:'c:MAM Online',label:'Online',desc:'Centre',icon:'globe'},{id:'c:all',label:'Everything',desc:'Both centres',icon:'layers'},
  {id:'b:room',label:'Label by room',icon:'door-open'},{id:'b:teacher',label:'Label by teacher',icon:'user-round'},
  {id:'cal',label:CAL.on?'Your calendar · '+CAL.on:'Connect your calendar',desc:CAL.on?(CAL.show?'Showing your events':'Hidden'):'Google or Outlook, like Claude Meetings',icon:CAL.on?'calendar-check':'calendar-plus'},{id:'print',label:'Print this '+TT.view,icon:'printer'}],
 onPick:id=>{if(id==='print')return window.print();if(id==='cal')return CAL.on?calManage():calConnect();else if(id.startsWith('c:'))TT.centre=id.slice(2);else if(id.startsWith('b:'))TT.by=id.slice(2);render()}});
window.addEventListener('click',e=>{const t=e.target.closest('[data-tcn],[data-tcv],[data-tctoday]');if(!t||curColl()!=='timetable')return;e.preventDefault();e.stopImmediatePropagation();
 if(t.dataset.tcv){TT.view=t.dataset.tcv;if(TT.view==='day'&&TT.w!==0){const L=sessionsOf(TT.w);const f=[0,1,2,3,4,5,6].find(d=>L.some(x=>x.day===d));TT.day=f==null?0:f}}
 else if(t.hasAttribute('data-tctoday')){TT.w=0;TT.day=(NOW.getDay()+6)%7}
 else{const n=+t.dataset.tcn;if(TT.view==='week')TT.w+=n;else{TT.day+=n;if(TT.day>6){TT.day=0;TT.w++}if(TT.day<0){TT.day=6;TT.w--}}}
 cs('timetable').sel=null;keepScroll(render)},true);
TT.attn=false;TT.pick=false;TT.pm=null;
function tcPicker(){const base=TT.pm||new Date(dayDate(TT.w,TT.view==='day'?TT.day:0)),y=base.getFullYear(),m=base.getMonth(),first=new Date(y,m,1),start=(first.getDay()),days=new Date(y,m+1,0).getDate(),sel=dayDate(TT.w,TT.view==='day'?TT.day:0);
 const cells=[];for(let i=0;i<start;i++)cells.push('<span></span>');
 for(let d=1;d<=days;d++){const dt=new Date(y,m,d),isT=dt.toDateString()===NOW.toDateString(),inSel=TT.view==='week'?(dt>=dayDate(TT.w,0)&&dt<=dayDate(TT.w,6)):dt.toDateString()===sel.toDateString(),has=D.classes.some(c=>DAYS[(dt.getDay()+6)%7]===c.day);
  cells.push('<button class="'+(inSel?'sel ':'')+(isT?'today ':'')+(has?'has':'')+'" data-tcdate="'+y+'-'+(m+1)+'-'+d+'">'+d+'</button>')}
 return '<div class="tc-pop" role="dialog" aria-label="Pick a date"><div class="tc-pop-h"><button class="tc-ib" data-tcpm="-1" aria-label="Previous month">'+ic('chevron-left')+'</button><b>'+first.toLocaleDateString('en-GB',{month:'long',year:'numeric'})+'</b><button class="tc-ib" data-tcpm="1" aria-label="Next month">'+ic('chevron-right')+'</button></div>'+
  '<div class="tc-pop-g">'+['S','M','T','W','T','F','S'].map(x=>'<small>'+x+'</small>').join('')+cells.join('')+'</div><div class="tc-pop-f"><button class="tc-tb" data-tcdate="today">Today</button></div></div>'}
window.addEventListener('click',e=>{const t=e.target.closest('[data-tcpick],[data-tcpm],[data-tcdate]');
 if(!t){if(TT.pick&&!e.target.closest('.tc-pop')){TT.pick=false;TT.pm=null;keepScroll(render)}return}
 e.preventDefault();e.stopImmediatePropagation();
 if(t.hasAttribute('data-tcpick')){TT.pick=!TT.pick;TT.pm=null;return keepScroll(render)}
 if(t.dataset.tcpm){const b=TT.pm||new Date(dayDate(TT.w,0));TT.pm=new Date(b.getFullYear(),b.getMonth()+(+t.dataset.tcpm),1);return keepScroll(render)}
 const v=t.dataset.tcdate,dt=v==='today'?new Date(NOW):new Date(...v.split('-').map((n,i)=>i===1?+n-1:+n));
 const mon0=dayDate(0,0),diff=Math.floor((new Date(dt.getFullYear(),dt.getMonth(),dt.getDate())-new Date(mon0.getFullYear(),mon0.getMonth(),mon0.getDate()))/864e5);
 TT.w=Math.floor(diff/7);TT.day=((diff%7)+7)%7;TT.pick=false;TT.pm=null;cs('timetable').sel=null;keepScroll(render)},true);
/* everything that needs a look this week, suggestions first (they come with a fix) */
function ttAttn(list){const sg=SUGGEST().filter(x=>/^(room|tch|cov)-/.test(x.id)),covered=new Set(),out=[];
 sg.forEach(x=>{const ses=/timetable/i.test(x.act||'')?list.find(y=>x.why.includes(y.cls.name)&&y.clash&&y.clash.length):null;out.push({i:x.i,t:x.t,s:x.why,btn:ses?'<button class="u-btn s sm" data-tts="'+ses.id+'">Open</button>':'<button class="u-btn sm" data-sgdo="'+x.id+'">'+esc(x.act||'Do it')+'</button>'});list.forEach(y=>{if(x.why.includes(y.cls.name))covered.add(y.id)})});
 list.filter(x=>!x.cancelled&&!covered.has(x.id)&&problems(x).some(p=>p[0]==='bad')).forEach(x=>out.push({i:'triangle-alert',t:x.cls.name+' · '+DAYS[x.day]+' '+hh(x.hour),s:problems(x).filter(p=>p[0]==='bad').map(p=>p[1]).join(' · '),btn:'<button class="u-btn s sm" data-tts="'+x.id+'">Open</button>'}));
 return out}
window.addEventListener('click',e=>{if(!e.target.closest('[data-tcattn]'))return;e.preventDefault();e.stopImmediatePropagation();TT.attn=!TT.attn;keepScroll(render)},true);
const ttPageCal=COLL.timetable.custom;COLL.timetable.custom=function(page){ttPageCal(page);const el=document.querySelector('.tt-wk');if(!el)return;
 const all=sessionsOf(TT.w),list=all.filter(x=>TT.centre==='all'||x.cls.centre===TT.centre||(TT.centre==='Lagos main'&&x.cls.mode==='hybrid'));
 el.outerHTML=ttCal(list,cs(page).sel);const bar=document.querySelector('.tt-bar2');if(bar)bar.remove();const tb=document.querySelector('.pg>.tabs');if(tb)tb.remove();
 /* calm page: no suggestion panel, banner or figure cards; one quiet line under the title, one pill in the calendar bar */
 ['.pg>.sug','.pg>.tt-iss','.pg>.u-banner','.pg>.stats'].forEach(q=>{const x=document.querySelector(q);if(x)x.remove()});
 const ph=document.querySelector('.pg>.ph');if(ph){const pr=ph.querySelector('[data-ttprint]');if(pr)pr.remove();
  const live=list.filter(x=>!x.cancelled),seats=live.reduce((n,x)=>n+x.cls.cap,0),used=live.reduce((n,x)=>n+x.cls.n,0),tch=new Set(live.map(x=>x.teacher)).size;
  ph.insertAdjacentHTML('afterend','<p class="tt-sub">'+pl(live.length,'session')+' · '+(seats?Math.round(used/seats*100):0)+'% of seats filled · '+pl(tch,'teacher')+'</p>')}
 const attn=ttAttn(list),tbar=document.querySelector('.tc-bar');
 if(tbar&&attn.length){const t=tbar.querySelector('.tc-tag')||tbar.querySelector('b');t.insertAdjacentHTML('afterend','<button class="tc-attn'+(TT.attn?' open':'')+'" data-tcattn aria-expanded="'+!!TT.attn+'"><i></i>'+attn.length+' need'+(attn.length===1?'s':'')+' a look'+ic(TT.attn?'chevron-up':'chevron-down')+'</button>');
  if(TT.attn)tbar.insertAdjacentHTML('afterend','<ul class="tc-list">'+attn.map(a=>'<li>'+ic(a.i)+'<span><b>'+esc(a.t)+'</b><small>'+esc(a.s)+'</small></span>'+a.btn+'</li>').join('')+'</ul>')}
 const sc=document.querySelector('.tc-body');if(sc&&window.lucide)lucide.createIcons({attrs:{class:'ac-ico'}})};

/* ── smarter calendar ──
   Blocks only carry a third line when something matters. Drag a block to move it: the slot under the
   pointer turns green when the room and teacher are free, red (with the reason) when they aren't.
   Click an empty slot to add a class there, with the teachers free at that hour offered first. */
const ROOMS_ALL=['Room 1','Room 2','Room 3','Room 4','Studio','Hall'];
function evNote(x){const p=problems(x),bad=p.find(q=>q[0]==='bad'),wait=p.find(q=>q[0]==='wait'),past=endOf(x)<=NOW,r=RG[x.id];
 if(x.cancelled)return ['off','Cancelled'];
 if(bad)return ['bad',bad[1].replace(/^Clash with /,'Same slot as ').replace(' · needs cover','').replace(' · vetting','')];
 if(wait)return ['wait',wait[1]];
 if(x.cover)return ['', 'Cover: '+x.teacher.replace(/^(Mrs|Mr|Ms) /,'')];
 if(x.moved)return ['','Moved this week'];
 if(past&&!r&&x.cls.mode==='onsite')return ['bad','No one scanned in'];
 if(past&&r){const n=Object.keys(r).length,h=Object.values(r).filter(v=>v==='present'||v==='late').length;if(n&&h/n<.8)return ['wait',h+' of '+n+' came'];return null}
 if(!past){const w=WAIT.filter(v=>v.cls===x.cls.id).length;if(x.cls.n>=x.cls.cap&&w)return ['','Full · '+w+' waiting'];if(x.cls.mode!=='onsite')return ['','Google Meet']}
 return null}
/* who/where is busy at a slot */
function slotCheck(x,day,hour,room){const L=sessionsOf(TT.w).filter(o=>o.id!==x.id&&!o.cancelled&&o.day===day&&o.hour<hour+(x.cls.dur||1)&&o.hour+(o.cls.dur||1)>hour);
 const r=room!=='Online'&&L.find(o=>o.room===room),t=L.find(o=>o.teacher===x.teacher);
 if(hour<8||hour+(x.cls.dur||1)>20)return {ok:false,why:'Outside opening hours'};
 if(r)return {ok:false,why:room+' has '+r.cls.name};if(t)return {ok:false,why:x.teacher.replace(/^(Mrs|Mr|Ms) /,'')+' teaches '+t.cls.name};
 const free=ROOMS_ALL.filter(rm=>!L.some(o=>o.room===rm));return {ok:true,why:'Free · '+room,free}}
/* re-render blocks with the calmer content and make them draggable */
const ttCalSmart=ttCal;ttCal=function(list,sel){let h=ttCalSmart(list,sel);return h};
const ttCustomSmart=COLL.timetable.custom;COLL.timetable.custom=function(page){ttCustomSmart(page);
 document.querySelectorAll('.tc-ev').forEach(el=>{const x=sessionsOf(TT.w).find(s=>s.id===el.dataset.tts);if(!x)return;const n=evNote(x),chip=el.querySelector('.tc-chip');if(chip)chip.remove();
  el.classList.remove('bad','wait');if(n&&n[0]&&n[0]!=='off')el.classList.add(n[0]);
  if(n)el.insertAdjacentHTML('beforeend','<span class="tc-note '+n[0]+'">'+esc(n[1])+'</span>');
  if(!x.cancelled&&endOf(x)>NOW)el.classList.add('dr');else el.classList.add('fixed')});
 document.querySelectorAll('.tc-col').forEach((c,i)=>{c.dataset.ci=i});
 if(window.lucide)lucide.createIcons({attrs:{class:'ac-ico'}})};
/* map a point in a column to day / hour / room */
function colInfo(col,y){const tc=col.closest('.tc'),body=col.closest('.tc-body'),rows=body.querySelectorAll('.tc-hrs span'),h0=ttH0(),hour=h0+Math.floor(y/TT_ROW);
 const i=+col.dataset.ci;if(tc.classList.contains('day')){const lanes=[...tc.querySelectorAll('.tc-head .tc-d.lane b')].map(b=>b.textContent);const full=sessionsOf(TT.w).filter(s=>s.day===TT.day).map(s=>TT.by==='room'?s.room:s.teacher);const lane=[...new Set(full)].sort()[i];return {day:TT.day,hour,room:TT.by==='room'?lane:null,teacher:TT.by==='teacher'?lane:null}}
 const days=[...tc.querySelectorAll('.tc-head .tc-d')].map(d=>DAYS.indexOf(d.querySelector('small').textContent));return {day:days[i],hour,room:null}}
function ttH0(){const el=document.querySelector('.tc-hrs span:nth-child(2)');return el?+(el.textContent||'10:00').slice(0,2)-1||9:9}
/*DRAG*/
/* click an empty slot to add a class there */
window.addEventListener('click',e=>{const col=e.target.closest('.tc-col');if(!col||e.target.closest('.tc-ev')||curColl()!=='timetable')return;
 const r=col.getBoundingClientRect(),inf=colInfo(col,e.clientY-r.top),day=inf.day,hour=inf.hour;if(day==null||day<0)return;
 const busy=sessionsOf(TT.w).filter(o=>!o.cancelled&&o.day===day&&o.hour===hour),freeR=ROOMS_ALL.filter(rm=>!busy.some(o=>o.room===rm)).concat(['Online']),
  tch=[...new Set(D.staff.filter(t=>t.kind==='Teacher'&&cleared(t)).map(t=>t.name))],freeT=tch.filter(t=>!busy.some(o=>o.teacher===t)),busyT=tch.filter(t=>busy.some(o=>o.teacher===t));
 Modal.open({title:'New class · '+DAYS[day]+' '+hh(hour),sub:freeR.length-1+' rooms and '+pl(freeT.length,'teacher')+' free at this time',
  fields:[{id:'name',l:'Class name',req:1},{id:'teacher',l:'Teacher',type:'select',req:1,half:1,opts:freeT.map(t=>[t,t]).concat(busyT.map(t=>[t,t+' · busy then'])),v:inf.teacher&&freeT.includes(inf.teacher)?inf.teacher:freeT[0],check:v=>busyT.includes(v)?'Teaching another class at this time':''},
   {id:'room',l:'Room',type:'select',req:1,half:1,opts:freeR.map(x=>[x,x]),v:inf.room&&freeR.includes(inf.room)?inf.room:freeR[0]},{id:'cap',l:'Places',v:'10',half:1}],submit:'Add to the timetable',
  onSave:v=>{const c={id:'k'+(D.classes.length+40),name:v.name,teacher:v.teacher,day:DAYS[day],hour,room:v.room,n:0,cap:+v.cap||10,att:0,mode:v.room==='Online'?'online':'onsite',dur:1,centre:v.room==='Online'?'MAM Online':'Lagos main'};D.classes.push(c);render();toast(v.name+' added · '+DAYS[day]+' '+hh(hour),()=>{D.classes.splice(D.classes.indexOf(c),1);render()})}})});
/* registers fill themselves now, so the session panel stops offering to take one */
const ttPanelS=COLL.timetable.panel;COLL.timetable.panel=s=>{const p=ttPanelS(s);p.actions=p.actions.filter(a=>a[0]!=='Take register');if(!p.actions.length)p.actions=[['Move this session','move',1]];if(!p.actions.some(a=>a[2]))p.actions[0][2]=1;
 p.groups=(p.groups||[]).map(g=>g&&g.rows?Object.assign({},g,{rows:g.rows.map(r=>r[0]==='Register'?['Register',endOf(s)<=NOW?(RG[s.id]?Object.values(RG[s.id]).filter(v=>v==='present'||v==='late').length+' of '+Object.keys(RG[s.id]).length+' came · from the '+(s.cls.mode==='onsite'?'door':'Meet'):'No scans'):'Fills itself from the '+(s.cls.mode==='onsite'?'check-in desk':'Google Meet joins')]:r)}):g);return p};

/* ── pointer drag: works with mouse, pen and touch, and only for sessions still to come ── */
let PD=null;
const tcInfoAt=(cx,cy)=>{const el=document.elementFromPoint(cx,cy),col=el&&el.closest&&el.closest('.tc-col');if(!col)return null;const r=col.getBoundingClientRect();return {col,inf:colInfo(col,cy-r.top)}};
document.addEventListener('pointerdown',e=>{const el=e.target.closest&&e.target.closest('.tc-ev');if(!el||e.button!==0)return;const x=sessionsOf(TT.w).find(s=>s.id===el.dataset.tts);if(!x)return;
 const r=el.getBoundingClientRect();PD={x,el,sx:e.clientX,sy:e.clientY,off:e.clientY-r.top,moved:false,ok:el.classList.contains('dr')}});
document.addEventListener('pointermove',e=>{if(!PD)return;const dx=e.clientX-PD.sx,dy=e.clientY-PD.sy;if(!PD.moved&&Math.hypot(dx,dy)<6)return;
 if(!PD.moved){PD.moved=true;if(!PD.ok){toast(PD.x.cancelled?'This session is cancelled':'This session has already happened. Only upcoming sessions can move.');PD=null;return}PD.el.classList.add('ghost');document.body.classList.add('tc-dragging')}
 e.preventDefault();const hit=tcInfoAt(e.clientX,e.clientY-PD.off+8);let g=document.querySelector('.tc-drop');
 if(!hit){if(g)g.remove();PD.tgt=null;return}
 const room=hit.inf.room||PD.x.room,ck=slotCheck(PD.x,hit.inf.day,hit.inf.hour,room);PD.tgt={inf:hit.inf,room,ck};
 if(!g){g=document.createElement('div')}if(g.parentElement!==hit.col)hit.col.appendChild(g);
 g.style.top=((hit.inf.hour-ttH0())*TT_ROW+2)+'px';g.style.height=((PD.x.cls.dur||1)*TT_ROW-5)+'px';g.className='tc-drop '+(ck.ok?'ok':'no');g.innerHTML='<b>'+esc(PD.x.cls.name)+' · '+DAYS[hit.inf.day]+' '+hh(hit.inf.hour)+'</b><small>'+esc(ck.ok?'Room and teacher free':ck.why)+'</small>'},{passive:false});
document.addEventListener('pointerup',e=>{if(!PD)return;const d=PD;PD=null;document.body.classList.remove('tc-dragging');const g=document.querySelector('.tc-drop');if(g)g.remove();if(d.el)d.el.classList.remove('ghost');
 if(!d.moved)return;window.__tcNoClick=Date.now();if(!d.tgt)return;const {inf,room,ck}=d.tgt,x=d.x;
 if(inf.day===x.day&&inf.hour===x.hour&&room===x.room)return;if(!ck.ok)return toast('Can’t move there: '+ck.why);
 Modal.open({title:'Move '+x.cls.name,sub:DAYS[x.day]+' '+hh(x.hour)+' · '+x.room+'  →  '+DAYS[inf.day]+' '+hh(inf.hour)+' · '+room,intro:'The room and '+x.teacher+' are free then. '+pl(x.cls.n,'family','families')+' will be told by WhatsApp, with the new time on their calendar.',
  fields:[{id:'scope',l:'Move',type:'select',req:1,v:'once',opts:[['once','Just this week'],['always','Every week from now']]}],submit:'Move it',
  onSave:v=>{if(v.scope==='always'){const was={day:x.cls.day,hour:x.cls.hour,room:x.cls.room};x.cls.day=DAYS[inf.day];x.cls.hour=inf.hour;x.cls.room=room;render();toast(x.cls.name+' now runs '+DAYS[inf.day]+' '+hh(inf.hour)+' every week',()=>{Object.assign(x.cls,was);render()})}
   else{const k=x.id,was=MOVED[k];MOVED[k]={day:inf.day,hour:inf.hour,room};render();toast('Moved for this week · families told',()=>{if(was)MOVED[k]=was;else delete MOVED[k];render()})}}})});
/* a drag shouldn't also count as a click */
window.addEventListener('click',e=>{if(window.__tcNoClick&&Date.now()-window.__tcNoClick<300&&e.target.closest('.tc')){e.preventDefault();e.stopImmediatePropagation()}},true);

/* ── your own calendar, as in Claude Meetings ── */
const CAL={on:null,email:'',show:true};
const calEvents=w=>{const ev=[[0,10,1,'Weekly management meeting','meet','Online · Google Meet'],[1,14,.5,'Call: Okonkwo family about fees','phone','Phone'],[3,16,1,'Piano tuner visit','wrench','Room 2'],[4,13,1,'Interview: piano teacher','meet','Online · Google Meet'],[5,8,1,'Showcase set-up walkthrough','users','Hall']];
 return ev.map((e,i)=>({id:'ce'+w+'-'+i,day:e[0],hour:e[1],dur:e[2],t:e[3],k:e[4],where:e[5],date:dayDate(w,e[0])}))};
function calConnect(){Modal.open({title:'Connect your calendar',sub:'Your events show beside the classes, so you can plan around both',intro:'We read your event times and titles. We never change your calendar, unless you ask to add a class to it.',
 fields:[{id:'p',l:'Calendar',type:'select',req:1,v:'Google Calendar',opts:[['Google Calendar','Google Calendar'],['Microsoft Outlook','Microsoft Outlook']]},{id:'e',l:'Account',type:'email',req:1,v:'funmi@mamacademy.ng'},{id:'add',l:'Also put MAM classes on that calendar',type:'select',v:'no',opts:[['no','No, just show my events here'],['mine','Yes, the classes I’m responsible for'],['all','Yes, every class']]}],submit:'Connect',
 onSave:v=>{CAL.on=v.p;CAL.email=v.e;CAL.show=true;CAL.add=v.add;keepScroll(render);toast(v.p+' connected · your events are on the timetable')}})}
function calManage(){Modal.open({title:'Your calendar',sub:CAL.on+' · '+CAL.email,intro:'Your events show on the timetable in grey. Only you see them.',fields:[{id:'s',l:'On the timetable',type:'select',v:CAL.show?'show':'hide',opts:[['show','Show my events'],['hide','Hide my events']]}],submit:'Save',
 onSave:v=>{CAL.show=v.s==='show';keepScroll(render)},extra:null});}
window.addEventListener('click',e=>{const t=e.target.closest('[data-tcconnect],[data-tccal],[data-cev]');if(!t)return;e.preventDefault();e.stopImmediatePropagation();
 if(t.hasAttribute('data-tcconnect'))return calConnect();
 if(t.hasAttribute('data-tccal')){CAL.show=!CAL.show;return keepScroll(render)}
 const ev=calEvents(TT.w).find(x=>x.id===t.dataset.cev);if(!ev)return;
 Modal.open({title:ev.t,sub:DAYS[ev.day]+' '+ev.date.getDate()+' '+ev.date.toLocaleDateString('en-GB',{month:'short'})+' · '+hh(ev.hour)+'–'+(ev.dur<1?String(ev.hour).padStart(2,'0')+':30':hh(ev.hour+ev.dur)),intro:'From your '+CAL.on+'. '+ev.where+'.',fields:[],submit:ev.k==='meet'?'Join Google Meet':'Close',
  onSave:()=>{if(ev.k==='meet'){try{window.open('https://meet.google.com/','_blank','noopener')}catch(_){}toast('Opening Google Meet…')}}})},true);
/* draw your events into the week (and the day, when it's that day) */
const ttCustomCal=COLL.timetable.custom;COLL.timetable.custom=function(page){ttCustomCal(page);const on=document.querySelector('.tc-ev.on');if(on&&document.querySelector('.with-panel .tc'))on.scrollIntoView({block:'nearest',inline:'center'});if(!CAL.on||!CAL.show)return;const h0=ttH0(),evs=calEvents(TT.w);
 if(TT.view==='week'){document.querySelectorAll('.tc-col').forEach((c,i)=>{evs.filter(x=>x.day===i).forEach(x=>c.insertAdjacentHTML('beforeend','<button class="tc-cev" data-cev="'+x.id+'" style="top:'+((x.hour-h0)*TT_ROW+2)+'px;height:'+(x.dur*TT_ROW-5)+'px"><b>'+esc(x.t)+'</b><small>'+hh(x.hour)+' · '+esc(x.where)+'</small></button>'))})}
 else{const L=evs.filter(x=>x.day===TT.day);if(L.length){const bar=document.querySelector('.tc-bar');if(bar)bar.insertAdjacentHTML('afterend','<div class="tc-mine">'+ic('calendar-check')+'<span>Your day: '+L.map(x=>hh(x.hour)+' '+esc(x.t)).join(' · ')+'</span></div>')}}
 if(window.lucide)lucide.createIcons({attrs:{class:'ac-ico'}})};

/* ── session panel: online sessions can be joined from here; the long desk button goes to "more" ── */
const ttPanelJ=COLL.timetable.panel;COLL.timetable.panel=s=>{const p=ttPanelJ(s),onl=s.cls.mode!=='onsite',live=!s.cancelled&&endOf(s)>NOW;
 let acts=p.actions.filter(a=>a[0]!=='Open the check-in desk').map(a=>[a[0],a[1],0,a[3]]);
 if(onl&&live)acts=[['Join Google Meet','video',1]].concat(acts);else if(acts.length)acts[0][2]=1;
 if(!onl)acts.push(['Open the check-in desk','qr-code',0]);p.actions=acts;return p};
PACT.timetable['Join Google Meet']=s=>{try{window.open('https://meet.google.com/mam-'+s.cls.id+'-class','_blank','noopener')}catch(_){}toast('Opening Google Meet for '+s.cls.name+'…')};

/* Ask: update the conversation in place instead of rebuilding the panel, so nothing flashes */
const askRenderSteady=askRender;askRender=function(){const el=document.getElementById('askp');
 if(!ASK.open||!el||!el.querySelector('.ask-log'))return askRenderSteady();
 const typed=(document.getElementById('askin')||{}).value||'',lg=el.querySelector('.ask-log'),before=lg.querySelectorAll('.ask-q').length;
 const tmp=document.createElement('div');tmp.style.display='none';document.body.appendChild(tmp);
 /* build into a throwaway node by borrowing the real renderer */
 tmp.id='askp';el.id='askp-live';askRenderSteady();const fresh=document.getElementById('askp');el.id='askp';fresh.remove();
 const nl=fresh.querySelector('.ask-log');lg.innerHTML=nl.innerHTML;
 const qs=lg.querySelectorAll('.ask-q');for(let i=before;i<qs.length;i++){qs[i].classList.add('ask-new');if(qs[i].nextElementSibling)qs[i].nextElementSibling.classList.add('ask-new')}
 if(window.lucide)lucide.createIcons({attrs:{class:'ac-ico'}});
 const ta=document.getElementById('askin');if(ta){ta.value=document.activeElement===ta&&!typed?'':''; if(typed&&before===qs.length)ta.value=typed;ta.style.height='auto';ta.focus()}
 lg.scrollTo({top:lg.scrollHeight,behavior:'smooth'})};
