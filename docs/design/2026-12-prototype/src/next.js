/* ── From the research (7 Dec): consent per purpose with one-tap withdraw (NDPA s.26, s.31),
   a weekly family summary (Google Classroom guardian summaries), self-booked make-up lessons from credits (Opus1),
   and a teacher's voice reply on each hand-in (Seesaw). ── */

/* ═══ Consent per purpose ═══ */
const CONS_P=[['photos','Photos in MAM posts and on the noticeboard','Faces may appear in class photos MAM shares with families.'],
 ['record','Recordings kept for the teacher','Hand-in recordings stay in MAM, seen only by the teacher and you. Needed to hand in work.'],
 ['recital','Recital video shared with other families','The recital film goes to the families of performers only, never public.'],
 ['programme','First name in the printed programme','Only the first name and the piece.'],
 ['web','Photos on MAM’s website and social media','Public. We always ask again before using a specific picture.']];
const CONS={};PKIDS.forEach((k,i)=>{CONS[k.id]={photos:1,record:1,recital:i?0:1,programme:1,web:0,log:[[new Date(2026,8,14,10,12),'All answered at enrolment','Folake Adebayo']]}});
function consPanel(){return '<section class="cn-p"><header><div><h2>What you’ve agreed to</h2><p>Each one is separate. Change any of them at any time; it takes effect straight away.</p></div></header>'+
 '<div class="cn-grid" style="--n:'+PKIDS.length+'"><span class="cn-h"></span>'+PKIDS.map(k=>'<span class="cn-h">'+esc(k.first)+'</span>').join('')+
 CONS_P.map(p=>'<span class="cn-q"><b>'+esc(p[1])+'</b><small>'+esc(p[2])+'</small></span>'+PKIDS.map(k=>{const on=!!CONS[k.id][p[0]];return '<span class="cn-c"><button class="k5-sw'+(on?' on':'')+'" role="switch" aria-checked="'+on+'" aria-label="'+esc(p[1]+' for '+k.first)+'" data-cons="'+k.id+'|'+p[0]+'"><i></i></button><em>'+(on?'Yes':'No')+'</em></span>'}).join('')).join('')+'</div>'+
 '<details class="cn-log"><summary>'+ic('history')+'History of changes</summary><ul>'+PKIDS.flatMap(k=>CONS[k.id].log.map(l=>[l[0],k.first+': '+l[1],l[2]])).sort((a,b)=>b[0]-a[0]).map(l=>'<li><b>'+esc(l[1])+'</b><small>'+D.fd(l[0])+' '+String(l[0].getHours()).padStart(2,'0')+':'+String(l[0].getMinutes()).padStart(2,'0')+' · '+esc(l[2])+'</small></li>').join('')+'</ul></details></section>'}

/* ═══ Make-up credits ═══ */
const MKC=[{id:'mc1',kid:PKIDS[0].id,from:'Sat 29 Nov',why:'Away · told us in advance',exp:new Date(2027,0,31),used:null}];
const mkSlots=kid=>{const k=STU.find(s=>s.id===kid),c=clsById(k.classes[0]),co=courseOf(c),d=(n,h)=>{const x=new Date(NOW);x.setDate(x.getDate()+n);x.setHours(h,0,0,0);return x};
 /* MAM runs make-up hours each week, plus spare places in other classes of the same instrument */
 return [[d(4,16),'Make-up hour · '+co,'Studio 2',c.teacher,3],[d(5,17),co+' 3',c.room,'Ms Tolu Bello',1],[d(11,16),'Make-up hour · '+co,'Studio 2',c.teacher,4],[d(14,10),co+' 1',c.room,'Mr Femi Ojo',2]]
  .map(a=>({date:a[0],day:(a[0].getDay()+6)%7,hour:a[0].getHours(),cls:{name:a[1],teacher:a[3],cap:a[4],n:0},room:a[2]}))};
function mkCard(){const open=MKC.filter(m=>!m.used);if(!open.length&&!MKC.some(m=>m.used))return '';
 return '<section class="nx-card"><h3 class="pk-sh2">Make-up lessons</h3>'+MKC.map(m=>{const k=STU.find(s=>s.id===m.kid);return '<div class="nx-row">'+ic(m.used?'calendar-check':'ticket')+'<span><b>'+(m.used?esc(k.first)+' · booked '+esc(m.used):'1 make-up for '+esc(k.first))+'</b><small>'+(m.used?'In your calendar. Cancel up to 24 hours before and the credit comes back.':'For '+esc(m.from)+' · use by '+D.fd(m.exp))+'</small></span>'+(m.used?'':'<button class="spill" data-mkbook="'+m.id+'">Book</button>')+'</div>'}).join('')+'</section>'}

/* ═══ Weekly summary ═══ */
const WSUM={on:true,ch:'WhatsApp',day:'Sunday',at:'18:00'};
function wsumBody(){return PKIDS.map(k=>{const c=clsById(k.classes[0]),n=kidNext(k);return '<div class="ws-k"><b>'+esc(k.first)+' · '+esc(c.name)+'</b><ul><li>'+ic('calendar')+'Next class: '+(n?DAYS[n.day]+' '+n.date.getDate()+' '+hh(n.hour)+' · '+esc(n.room):'none booked')+'</li><li>'+ic('clipboard-list')+'This week’s task: '+esc(spx(c).task.title)+'</li><li>'+ic('music-2')+'Practice: '+((PRACT[k.id]||[]).filter(x=>x>0).length)+' of 7 days</li></ul></div>'}).join('')+'<div class="ws-k"><b>From MAM</b><ul><li>'+ic('star')+'December showcase, Sat 12 Dec</li><li>'+ic('wallet')+'TONI fees due Mon 18 Jan</li></ul></div>'}
function wsumCard(){return '<section class="nx-card"><h3 class="pk-sh2">Weekly summary</h3><div class="nx-row">'+ic(WSUM.on?'mail-check':'mail-x')+'<span><b>'+(WSUM.on?'Every '+WSUM.day+' at '+WSUM.at+' by '+WSUM.ch:'Off')+'</b><small>Next class, tasks, practice days and MAM news for each child, in one message.</small></span><button class="spill s" data-wsum>Preview</button></div></section>'}

const renderNX=_render;_render=function(){renderNX();const h=location.hash.slice(1);
 if(h==='parent/forms'){const m=document.querySelector('.scroll .pg, .pg');if(m&&!m.querySelector('.cn-p')){const t=m.querySelector('[role=tablist], .tabs, nav')||m.firstElementChild;(t&&t.parentElement===m?t:m.firstElementChild).insertAdjacentHTML('afterend',consPanel())}}
 if(h==='parent/home'||h==='parent'){const hd=[...document.querySelectorAll('.pk-sh2')].find(x=>/Coming up/.test(x.textContent));if(hd&&!document.querySelector('.nx-card')){hd.parentElement.insertAdjacentHTML('beforeend',mkCard()+wsumCard())}}};

/* ═══ Teacher voice replies ═══ */
const VR={};VR[(typeof KID!=='undefined'?KID.name:'')]={by:'Mr Segun Ade',dur:'0:24',t:'Lovely steady beat! Next time, try the fill a bit slower.'};VR[ME_S.name]={by:ME_S.teacher||'Mr Femi Ojo',dur:'0:31',t:'Great tone in the Romanza. Keep the thumb relaxed in bar 12.'};
const ModalOpenNX=Modal.open;Modal.open=function(cfg){if(cfg&&/^Mark /.test(cfg.title||'')&&portalOf()==='teach'){const who=cfg.title.slice(5);VRT.who=who;VRT.st=0;
  cfg=Object.assign({},cfg,{introHtml:(cfg.introHtml||'')+'<div class="vr-box" id="vrbox">'+vrInner()+'</div>'});const sv=cfg.onSave;cfg.onSave=function(v){const r=sv?sv.apply(this,arguments):undefined;if(VRT.st===2){VR[who]={by:ME_T.name,dur:'0:'+String(VRT.sec).padStart(2,'0'),t:''};toast('Marked, with your voice reply')}return r}}
 return ModalOpenNX.apply(this,[cfg].concat([].slice.call(arguments,1)))};
const VRT={who:'',st:0,sec:0,tm:null};
function vrInner(){return VRT.st===0?'<button type="button" class="vr-rec" data-vr>'+ic('mic')+'Record a voice reply</button><small>Children often understand a spoken comment better than a written one.</small>':
 VRT.st===1?'<button type="button" class="vr-rec on" data-vr>'+ic('square')+'Stop · <span id="vrs">0:'+String(VRT.sec).padStart(2,'0')+'</span></button><small>Recording… keep it under a minute.</small>':
 '<span class="vr-done">'+ic('circle-check')+'Voice reply · 0:'+String(VRT.sec).padStart(2,'0')+'</span><button type="button" class="lk sm" data-vr>Record again</button>'}
document.addEventListener('click',e=>{const t=e.target.closest('[data-vr]');if(!t)return;e.preventDefault();e.stopPropagation();
 if(VRT.st===1){clearInterval(VRT.tm);VRT.st=2}else{VRT.st=1;VRT.sec=0;VRT.tm=setInterval(()=>{VRT.sec=Math.min(59,VRT.sec+1);const s=document.getElementById('vrs');if(s)s.textContent='0:'+String(VRT.sec).padStart(2,'0')},1000)}
 const b=document.getElementById('vrbox');if(b)b.innerHTML=vrInner()},true);
const vrCard=(name,cls)=>{const v=VR[name];if(!v)return '';return '<div class="vr-card '+(cls||'')+'"><button class="k5-pb" data-kmsg aria-label="Play '+esc(v.by)+'’s voice reply">'+ic(KS&&KS.msg?'pause':'play')+'</button><span><b>'+esc(v.by)+' replied</b><small>Voice note · '+v.dur+(v.t?' · “'+esc(v.t)+'”':'')+'</small></span></div>'};
/* show it to the child on Show and in the class job, and to students on the course page */
const kShowNX=kShow;kShow=function(){kShowNX();{const a=document.querySelector('.kf-main .k2-aside');if(a&&VR[KID.name])a.insertAdjacentHTML('afterbegin','<section class="k2-card">'+'<small>Last time</small>'+vrCard(KID.name)+'</section>')}};
const kClassNX=kClass;kClass=function(){kClassNX();const j=document.querySelector('.kf-main .k3-job');if(j&&VR[KID.name])j.insertAdjacentHTML('beforeend',vrCard(KID.name,'in'))};
const scCourseNX=scCourse;scCourse=function(k){let h=scCourseNX(k);const v=VR[ME_S.name];if(v)h=h.replace('<div class="cp-weeks">','<div class="vr-top">'+vrCard(ME_S.name)+'</div><div class="cp-weeks">');return h};

window.addEventListener('click',e=>{const t=e.target.closest('[data-cons],[data-mkbook],[data-wsum]');if(!t)return;e.preventDefault();e.stopImmediatePropagation();const d=t.dataset;
 if(d.cons){const [kid,p]=d.cons.split('|'),c=CONS[kid],k=STU.find(s=>s.id===kid),lab=CONS_P.find(x=>x[0]===p)[1];
  if(p==='record'&&c.record)return Modal.open({title:'Stop keeping '+k.first+'’s recordings?',sub:'Without this, '+k.first+' can’t hand in recorded work. Their teacher will mark in class instead.',fields:[],submit:'Withdraw',onSave:()=>{c.record=0;c.log.push([new Date(NOW.getTime()+60000),'Withdrew: '+lab,PFAM.guardian]);render();toast('Withdrawn. The teacher has been told.')}});
  c[p]=c[p]?0:1;c.log.push([new Date(NOW.getTime()+60000),(c[p]?'Agreed: ':'Withdrew: ')+lab,PFAM.guardian]);keepScroll(render);return toast(c[p]?'Agreed for '+k.first:'Withdrawn for '+k.first+'. It takes effect now.',()=>{c[p]=c[p]?0:1;c.log.pop();render()})}
 if(d.mkbook){const m=MKC.find(x=>x.id===d.mkbook),slots=mkSlots(m.kid),k=STU.find(s=>s.id===m.kid);
  return Modal.open({title:'Book a make-up for '+k.first,sub:'Any '+courseOf(clsById(k.classes[0]))+' class with a free place. The teacher sees what '+k.first+' is working on.',fields:[{id:'s',l:'Choose a class',type:'select',req:1,opts:slots.map((s,i)=>[i,DAYS[s.day]+' '+s.date.getDate()+' '+s.date.toLocaleDateString('en-GB',{month:'short'})+' · '+hh(s.hour)+' · '+s.cls.name+' · '+s.cls.teacher+' · '+s.room+' · '+(s.cls.cap-s.cls.n)+' free'])}],submit:'Book it',onSave:v=>{const s=slots[+v.s];m.used=DAYS[s.day]+' '+s.date.getDate()+' '+s.date.toLocaleDateString('en-GB',{month:'short'})+' '+hh(s.hour);render();toast('Booked. It’s in your calendar.')}})}
 if(t.hasAttribute('data-wsum'))return Modal.open({title:'Your weekly summary',sub:'What arrives every '+WSUM.day+' at '+WSUM.at+'.',introHtml:'<div class="ws-prev"><p class="ws-hi">Hello '+esc(PFAM.guardian.split(' ')[0])+', here’s the week ahead at MAM.</p>'+wsumBody()+'</div>',
  fields:[{id:'ch',l:'Send by',type:'select',v:WSUM.ch,opts:['WhatsApp','Email','Both','Don’t send']},{id:'day',l:'Day',type:'select',v:WSUM.day,opts:['Friday','Saturday','Sunday']}],submit:'Save',onSave:v=>{WSUM.on=v.ch!=='Don’t send';WSUM.ch=v.ch;WSUM.day=v.day;render();toast(WSUM.on?'Saved. Next one '+v.day+'.':'Weekly summary turned off')}})},true);
