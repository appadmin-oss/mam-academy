/* ── Children's portal (KTAMS 5–8), from the approved designs: Home, Play, Show my teacher (record → send),
   My class (counted in sleeps), My music, My journey (Starter → Grand Master), and "Is something wrong?".
   Big type, one thing per card, "Read it to me" on every page, nothing about money ("Ask your grown-up").
   The teacher sees what they play; their grown-up sees which days. Hand-ins go into the class space. ── */
const KID=STU.find(s=>s.name==='Femi Bakare')||STU[0];
const KCLS=()=>clsById(KID.classes[0]);
const KT=()=>KCLS().teacher,KTL=()=>KCLS().teacher.replace(/^(Mrs|Mr|Ms) /,'Mr ').split(' ').slice(0,1)[0]+' '+lastName(KCLS().teacher);
const KS={week:[1,0,1,0,0,1,0],played:false,stars:23,show:{st:'idle'},song:null,worry:null,moment:false};
PACC.kids={t:KID.name,s:'Student · '+KCLS().name+' · age 7'};
PNAV.kids=[[null,[['home','Home','house'],['play','Play','circle-play'],['show','Show '+KTL(),'mic',{n:1}],['class','My class','calendar-check']]],['More',[['music','My music','music'],['journey','My journey','map'],['space','Class space','school'],['help','Is something wrong?','shield']]]];
MENUS.view=(o=>()=>{const m=o();m.items.push({id:'kids',label:'Children’s portal',desc:KID.first+' · age 7 · preview',icon:'smile'});const pick=m.onPick;m.onPick=id=>id==='kids'?(P_OPEN=null,location.hash='kids/home'):pick(id);return m})(MENUS.view);
const LEVELS=[['Starter','sprout'],['Explorer','compass'],['Player','music'],['Performer','mic'],['Star','star'],['Master','crown'],['Grand Master','trophy']];
const kLevel=()=>Math.min(LEVELS.length-1,Math.floor(KS.stars/12));
function kSay(txt){try{const u=new SpeechSynthesisUtterance(txt);u.rate=.92;u.lang='en-GB';speechSynthesis.cancel();speechSynthesis.speak(u)}catch(e){}toast('Reading it to you…')}
const kRead=t=>'<button class="kd-read" data-ksay="'+esc(t)+'">'+ic('volume-2')+'Read it to me</button>';
const kSleeps=()=>{const s=kidNext(KID);if(!s)return null;const d=Math.max(0,Math.round((new Date(s.date.toDateString())-new Date(NOW.toDateString()))/864e5));return {s,d}};
function kShell(page,title,inner){shell(page,[title],'<div class="pg kd">'+inner+'</div>')}
function kHome(){const n=kSleeps(),days=['M','T','W','T','F','S','S'],ti=(NOW.getDay()+6)%7,played=KS.week.filter(Boolean).length,lv=LEVELS[kLevel()];
 kShell('home','Home','<div class="kd-grid"><div>'+
  '<section class="kd-say"><h1>Hello, '+esc(KID.first)+'</h1><p>'+(KS.week[ti]?'You played today. Well done!':'Shall we play today?')+'</p>'+kRead('Hello '+KID.first+'. '+(KS.week[ti]?'You played today. Well done!':'Shall we play today?'))+'</section>'+
  '<section class="kd-week"><b>My week</b><div>'+days.map((d,i)=>'<span class="'+(KS.week[i]?'on ':'')+(i===ti?'today':'')+'"><i>'+(KS.week[i]?ic('check'):'')+'</i>'+d+'</span>').join('')+'</div><small>'+pl(played,'day')+' this week</small></section>'+
  '<section class="kd-play"><img src="assets/draw-drums.svg" alt="" onerror="this.remove()"><a class="kd-big" href="#kids/play">'+ic('play')+(KS.week[ti]?'Play again':'Play')+'</a></section>'+
  '</div><div>'+
  '<section class="kd-msg"><button class="kd-pbtn" data-kmsg aria-label="Play '+esc(KTL())+'’s message">'+ic(KS.msg?'pause':'play')+'</button><span><b>'+esc(KTL())+' heard your beat</b><span class="kd-wave">'+Array.from({length:26},(_,i)=>'<i style="height:'+(6+((i*7)%9)*3)+'px"'+(KS.msg&&i<10?' class="on"':'')+'></i>').join('')+'</span></span></section>'+
  (n?'<a class="kd-next" href="#kids/class"><span class="kd-k">My class</span><b>'+DAYS[n.s.day].replace('Sat','Saturday').replace('Sun','Sunday').replace('Wed','Wednesday')+'</b><small>'+(n.d===0?'Today':pl(n.d,'sleep'))+' · '+esc(n.s.room)+'</small><span class="kd-sleeps">'+Array.from({length:Math.min(n.d,7)},()=>'<i>'+ic('moon')+'</i>').join('')+'<i class="day">'+ic('drum')+'</i></span></a>':'')+
  '<div class="kd-hub"><a class="kd-card" href="#kids/show"><span class="ic">'+ic('mic')+'</span><b>Show '+esc(KTL())+'</b><small>'+(KS.show.st==='sent'?'Sent!':'1 to do')+'</small></a><a class="kd-card" href="#kids/music"><span class="ic">'+ic('music')+'</span><b>My music</b><small>3 songs</small></a><a class="kd-card" href="#kids/journey"><span class="ic">'+ic(lv[1])+'</span><b>My journey</b><small>'+esc(lv[0])+'</small></a></div>'+
  '</div></div>'+
  '<p class="kd-eye">'+ic('heart')+'<span>'+esc(KTL())+' listens to what you send him. Your grown-up sees your ticks too.</span></p>'+
  '<div class="kd-foot"><a class="kd-worry" href="#kids/help">'+ic('shield')+'Is something wrong? Tell us.</a><p class="kd-grown">'+ic('users')+'<span>Fees and forms? <b>Ask your grown-up.</b></span></p></div>')}
function kPlay(){const on=KS.playOn,secs=KS.secs||0,goal=300;
 kShell('play','Play','<section class="kd-stage'+(on?' on':'')+'"><h1>'+(KS.finished?'You did it!':on?'Keep going…':'Ready to play?')+'</h1><p>'+(KS.finished?'That’s today kept. '+KTL()+' will be pleased.':'Play your beat along with the music. '+Math.round(goal/60)+' minutes is perfect.')+'</p>'+
  '<div class="kd-ring" style="--p:'+Math.min(100,Math.round(secs/goal*100))+'"><b id="ksec">'+String(Math.floor(secs/60)).padStart(1,'0')+':'+String(secs%60).padStart(2,'0')+'</b></div>'+
  (KS.finished?'<a class="kd-big" href="#kids/home">'+ic('house')+'Back home</a>':'<button class="kd-big" data-kplay>'+ic(on?'pause':'play')+(on?'Pause':secs?'Keep playing':'Start')+'</button>')+(on?'<button class="kd-small" data-kdone>'+ic('check')+'I’m done</button>':'')+kRead(KS.finished?'You did it! That is today kept.':'Ready to play? Press start and play your beat along with the music.')+'</section>'+
  (KS.moment?'<div class="kd-moment" role="dialog" aria-label="Milestone"><div><span class="kd-medal">'+ic('star')+'</span><h2>5 days this month!</h2><p>You earned a star sticker.</p><button class="kd-big" data-kmoment>'+ic('sparkles')+'Yay!</button></div></div>':''))}
function kShow(){const st=KS.show.st;
 kShell('show','Show '+KTL(),'<section class="kd-stage"><span class="kd-step">Step '+(st==='sent'?'2 of 2':st==='have'?'2 of 2':'1 of 2')+'</span><h1>'+(st==='sent'?'Sent to '+esc(KTL())+'!':st==='have'?'Listen. Is it good?':st==='rec'?'Recording…':'Show '+esc(KTL())+' your beat')+'</h1><p>'+(st==='sent'?'He will listen and send you a message.':st==='have'?'You can try again as many times as you like.':st==='rec'?'Play now. Tap stop when you finish.':'Press the big button, then play.')+'</p>'+
  (st==='idle'?'<button class="kd-mic" data-krec aria-label="Record">'+ic('mic')+'</button>':st==='rec'?'<button class="kd-mic rec" data-kstop aria-label="Stop">'+ic('square')+'</button>':st==='have'?'<div class="kd-take"><button class="kd-pbtn" data-ktake aria-label="Listen">'+ic(KS.takeOn?'pause':'play')+'</button><span class="kd-wave big">'+Array.from({length:30},(_,i)=>'<i style="height:'+(8+((i*5)%9)*4)+'px"></i>').join('')+'</span></div><div class="kd-row"><button class="kd-small" data-kagain>'+ic('rotate-ccw')+'Try again</button><button class="kd-big" data-ksend>'+ic('send')+'Send to '+esc(KTL())+'</button></div>':'<span class="kd-medal">'+ic('check')+'</span><a class="kd-big" href="#kids/home">'+ic('house')+'Back home</a>')+
  kRead(st==='sent'?'Sent! Your teacher will listen and send you a message.':'Show your teacher your beat. Press the big button, then play.')+'</section><p class="kd-eye">'+ic('lock')+'<span>Only '+esc(KTL())+' and your grown-up hear this.</span></p>')}
function kClass(){const n=kSleeps(),k=KCLS();
 kShell('class','My class','<section class="kd-stage left"><h1>'+(n&&n.d===0?'Class is today!':n?pl(n.d,'sleep')+' until class':'My class')+'</h1>'+(n?'<div class="kd-sleeps big">'+Array.from({length:Math.min(n.d,7)},()=>'<i>'+ic('moon')+'</i>').join('')+'<i class="day">'+ic('drum')+'</i></div>':'')+
  '<ul class="kd-list"><li>'+ic('calendar')+'<span><b>'+(n?DAYS[n.s.day]+' '+n.s.date.getDate()+' '+n.s.date.toLocaleDateString('en-GB',{month:'long'}):'')+'</b><small>at '+(n?hh(n.s.hour):'')+'</small></span></li><li>'+ic('door-open')+'<span><b>'+esc(k.room)+'</b><small>at MAM Academy</small></span></li><li>'+ic('smile')+'<span><b>'+esc(k.teacher)+'</b><small>your teacher</small></span></li></ul>'+
  '<h2 class="kd-h2">Bring</h2><div class="kd-bring"><span>'+ic('id-card')+'My card</span><span>'+ic('drum')+'My sticks</span><span>'+ic('cup-soda')+'Water</span></div>'+kRead('Class is in '+(n?n.d:'a few')+' sleeps. Bring your card, your sticks and some water.')+'</section>')}
function kMusic(){const songs=[['Rock groove no. 4','The showcase song',3],['Steady beat','Warm-up',3],['Rain on the roof','New this week',1]];
 kShell('music','My music','<section class="kd-stage left"><h1>My music</h1><div class="kd-songs">'+songs.map((s,i)=>'<div class="kd-song"><button class="kd-pbtn" data-ksong="'+i+'" aria-label="Play '+esc(s[0])+'">'+ic(KS.song===i?'pause':'play')+'</button><span><b>'+esc(s[0])+'</b><small>'+esc(s[1])+'</small></span><span class="kd-stars">'+[0,1,2].map(j=>ic('star','s'+(j<s[2]?' on':''))).join('')+'</span></div>').join('')+'</div>'+kRead('My music. Three songs. Press play to listen.')+'</section>')}
function kJourney(){const lv=kLevel(),toNext=(lv+1)*12-KS.stars;
 kShell('journey','My journey','<section class="kd-stage left"><h1>My journey</h1><p>'+KS.stars+' stars · '+(lv<LEVELS.length-1?toNext+' more to '+LEVELS[lv+1][0]:'You are a Grand Master!')+'</p><ol class="kd-path">'+LEVELS.map((l,i)=>'<li class="'+(i<lv?'done':i===lv?'now':'')+'"><span>'+ic(i<lv?'check':l[1])+'</span><b>'+l[0]+'</b>'+(i===lv?'<small>You are here</small>':'')+'</li>').join('')+'</ol>'+kRead('You have '+KS.stars+' stars. You are a '+LEVELS[lv][0]+'.')+'</section>')}
function kHelp(){const opts=[['frown','I feel sad or worried'],['user-x','Someone was unkind to me'],['bandage','I got hurt'],['message-circle','Something else']];
 kShell('help','Is something wrong?','<section class="kd-stage left">'+(KS.worry?'<span class="kd-medal">'+ic('heart')+'</span><h1>Thank you for telling us.</h1><p>Ms Kemi Okoro looks after children at MAM. She will talk to you and your grown-up soon. You did the right thing.</p><a class="kd-big" href="#kids/home">'+ic('house')+'Back home</a>':
  '<h1>Is something wrong?</h1><p>You can tell us anything. A grown-up at MAM will help.</p><div class="kd-worries">'+opts.map(o=>'<button data-kworry="'+esc(o[1])+'">'+ic(o[0])+'<b>'+esc(o[1])+'</b></button>').join('')+'</div><p class="kd-eye">'+ic('phone')+'<span>If you are in danger now, tell a grown-up near you straight away.</span></p>')+kRead(KS.worry?'Thank you for telling us. A grown-up will talk to you soon.':'Is something wrong? You can tell us anything. A grown-up at MAM will help.')+'</section>')}
const renderKD=_render;_render=function(){const [a,b]=location.hash.slice(1).split('/');if(a!=='kids')return renderKD();
 return ({home:kHome,play:kPlay,show:kShow,class:kClass,music:kMusic,journey:kJourney,help:kHelp})[b||'home']?({home:kHome,play:kPlay,show:kShow,class:kClass,music:kMusic,journey:kJourney,help:kHelp})[b||'home']():kHome()};
let KTICK=null;
window.addEventListener('click',e=>{const t=e.target.closest('[data-ksay],[data-kmsg],[data-kplay],[data-kdone],[data-kmoment],[data-krec],[data-kstop],[data-ktake],[data-kagain],[data-ksend],[data-ksong],[data-kworry]');if(!t||portalOf()!=='kids')return;e.preventDefault();e.stopImmediatePropagation();const d=t.dataset,ti=(NOW.getDay()+6)%7;
 if(d.ksay!=null)return kSay(d.ksay);
 if(t.hasAttribute('data-kmsg')){KS.msg=!KS.msg;return keepScroll(render)}
 if(t.hasAttribute('data-kplay')){KS.playOn=!KS.playOn;clearInterval(KTICK);if(KS.playOn)KTICK=setInterval(()=>{KS.secs=(KS.secs||0)+1;const el=document.getElementById('ksec');if(el)el.textContent=Math.floor(KS.secs/60)+':'+String(KS.secs%60).padStart(2,'0');const r=document.querySelector('.kd-ring');if(r)r.style.setProperty('--p',Math.min(100,Math.round(KS.secs/300*100)))},1000);return keepScroll(render)}
 if(t.hasAttribute('data-kdone')){clearInterval(KTICK);KS.playOn=false;KS.finished=true;const was=KS.week[ti];KS.week[ti]=1;KS.stars+=2;const w=PRACT[KID.id];if(w)w[NOW.getDay()]+=Math.max(1,Math.round((KS.secs||60)/60));if(!was&&KS.week.filter(Boolean).length>=4)KS.moment=true;return keepScroll(render)}
 if(t.hasAttribute('data-kmoment')){KS.moment=false;KS.stars+=3;return keepScroll(render)}
 if(t.hasAttribute('data-krec')){KS.show.st='rec';return keepScroll(render)}
 if(t.hasAttribute('data-kstop')){KS.show.st='have';return keepScroll(render)}
 if(t.hasAttribute('data-ktake')){KS.takeOn=!KS.takeOn;return keepScroll(render)}
 if(t.hasAttribute('data-kagain')){KS.show.st='rec';return keepScroll(render)}
 if(t.hasAttribute('data-ksend')){KS.show.st='sent';KS.stars+=2;const S=spx(KCLS());S.posts.unshift({id:'pk'+Date.now(),by:KID.name,at:new Date(NOW),week:S.week.n,task:S.task.id,text:'',media:{kind:'audio',dur:'0:36'},claps:0,comments:[]});PNAV.kids[0][1][2][3]={};return keepScroll(render)}
 if(d.ksong!=null){KS.song=KS.song===+d.ksong?null:+d.ksong;return keepScroll(render)}
 if(d.kworry){KS.worry=d.kworry;if(typeof CASES!=='undefined')CASES.unshift({id:'cs'+Date.now(),who:KID.name,what:'Told us through the children’s portal: “'+d.kworry+'”',level:'Medium',st:'open',at:new Date(NOW),by:'Children’s portal',lead:'Kemi Okoro'});return keepScroll(render)}
},true);
/* the children's class space is the same space, in their own chrome */
const renderKDS=_render;_render=function(){const [a,b]=location.hash.slice(1).split('/');if(a==='kids'&&b&&b.startsWith('space')){const k=KCLS();if(SPXS.cls!==k.id){SPXS.cls=k.id;SPXS.tab='feed'}return spxApp(k)}return renderKDS()};

/* sidebar groups stay open while you move between their pages (a sub-page, or a page inside it, keeps its group open) */
window.addEventListener('click',e=>{const a=e.target.closest('.cf-sub a');if(!a)return;const grp=a.closest('.cf-sub').previousElementSibling;if(!grp)return;
 if(grp.dataset.ptog)P_OPEN=grp.dataset.ptog;else if(grp.dataset.tog)setTimeout(()=>{OPEN_SEC=grp.dataset.tog;render()},0)},true);
const pSideKeep=pSidebar;pSidebar=function(kind,page){const nav=PNAV[kind];if(P_OPEN===null&&page){const id=(page.match(/(s[a-z]*\d+)$/)||[])[1];if(id)nav.forEach(g=>g[1].forEach(x=>{const o=x[3]||{};if(Array.isArray(o.subs)&&o.subs.some(s=>s[0].endsWith(id)))P_OPEN=x[0]}))}return pSideKeep(kind,page)};
