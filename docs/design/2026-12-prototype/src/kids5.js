/* ── Children's portal, back to the approved designs (P-K5-*, "MAM · portals and components"), with the illustrations.
   Five places, same as the designs: Home · Practise · Learn · Classes · More, in a floating bar.
   MAM's own voice: serif titles, white cards, one amber action per screen, "Read it to me" everywhere.
   No game layer: no stars to chase, no path, no mascot. "This is your own journey. Nobody else is on it." ── */
const KILL={Drums:'drums',Piano:'piano',Guitar:'guitar',Voice:'mic',Violin:'notes',Theory:'metronome'};
/* Art for the children's portal: three jobs only (welcome on Home, the journey, a celebration). A slot names the JOB; assets/ill/<slot>-<instrument>.webp is the commissioned picture (see ILLUSTRATION.md), the line drawing is only the fallback until it exists. Never recoloured, faded, cropped or placed behind content. */
const kIll=(slot,cls)=>{const inst=KILL[courseOf(KCLS())]||'notes';return '<img class="kill '+(cls||'')+'" src="assets/ill/'+slot+'-'+inst+'.webp" onerror="this.onerror=null;this.src=\'assets/draw-'+inst+'.svg\'" alt="" aria-hidden="true" width="360" height="270" decoding="async">'};
const KLV=['Starter','Apprentice','Practitioner','Expert','Master','Grand Master'];
KS.lv=KS.lv==null?1:KS.lv;KS.log=KS.log||null;KS.big=KS.big||false;KS.voice=KS.voice==null?true:KS.voice;KS.feel=KS.feel||{};
const K5NAV=[['home','Home','house'],['practise','Practise','timer'],['learn','Learn','book-open'],['class','Classes','calendar-check'],['more','More','menu']];
const k5tab={home:'home',play:'practise',practise:'practise',learn:'learn',lesson:'learn',show:'learn',music:'learn',class:'class',classroom:'class',space:'class',more:'more',journey:'more',help:'more'};
kFrame=function(page,inner){const on=k5tab[page.replace(/-.*/,'')]||k5tab[page]||'home',ini=KID.name.split(' ').map(x=>x[0]).join('');
 $('#app').innerHTML='<div class="cl kf k5'+(KS.big?' big':'')+'"><header class="k5-top"><a class="k5-brand" href="#kids/home"><img src="assets/mam-logo.png" alt="MAM"></a><span class="sp"></span>'+
  '<button class="k5-grown" data-ddo="view" aria-label="Grown-ups: switch view">'+ic('users')+'</button><a class="k5-av" href="#kids/more" aria-label="Me">'+esc(ini)+'</a></header>'+
  '<main class="kf-main k5-main">'+inner+'</main>'+
  '<nav class="k5-nav" aria-label="Main">'+K5NAV.map(x=>'<a href="#kids/'+x[0]+'" class="'+(on===x[0]?'on':'')+'"'+(on===x[0]?' aria-current="page"':'')+'>'+ic(x[2])+'<span>'+x[1]+'</span>'+(x[0]==='learn'&&KS.show.st!=='sent'?'<i class="k5-dot" aria-label="1 to do"></i>':'')+'</a>').join('')+'</nav>'+
  '<div class="toast" id="toast" role="status">'+ic('circle-check')+'<span id="tmsg"></span><button id="tundo" hidden>Undo</button></div></div>'};
const k5Title=(t,sub,say)=>'<header class="k5-h"><h1>'+esc(t)+'</h1>'+(sub?'<p>'+esc(sub)+'</p>':'')+kRead(say||((sub?t+'. '+sub:t)))+'</header>';
const kRead5=kRead;

/* Home */
kHome=function(){const n=kSleeps(),ti=(NOW.getDay()+6)%7,played=KS.week[ti],k=KCLS(),days=['M','T','W','T','F','S','S'];
 kShell('home','Home','<div class="k5-home"><section class="k5-hero"><div class="k5-hi">'+k5Title('Hello, '+KID.first,played?'You played today.':'Shall we play today?')+
   '<div class="k5-week"><b>My week</b><div>'+days.map((d,i)=>'<span class="'+(KS.week[i]?'on ':'')+(i===ti?'today':'')+'"><i>'+(KS.week[i]?ic('check'):'')+'</i>'+d+'</span>').join('')+'</div>'+(played?'<small>'+ic('heart')+'That’s today kept.</small>':'')+'</div>'+
   '<a class="k5-go" href="#kids/practise">'+ic('play')+(played?'Play again':'Play now')+'</a></div>'+kIll('welcome','hero')+'</section>'+
  '<div class="k5-tiles">'+
   '<button class="k5-msg" data-kmsg>'+'<span class="k5-pb">'+ic(KS.msg?'pause':'play')+'</span><span><b>'+esc(KTL())+' heard your beat</b><span class="kd-wave">'+Array.from({length:22},(_,i)=>'<i style="height:'+(6+((i*7)%9)*3)+'px"'+(KS.msg&&i<9?' class="on"':'')+'></i>').join('')+'</span></span></button>'+
   (n?'<a class="k5-tile" href="#kids/class"><span class="k5-ti">'+ic('calendar-check')+'</span><span><b>My class</b><small>'+(n.d===0?'Today':kDay(n.s))+' · '+(n.d===0?esc(n.s.room):pl(n.d,'sleep')+' · '+esc(n.s.room))+'</small></span>'+ic('chevron-right')+'</a>':'')+
   '<a class="k5-tile" href="#kids/show"><span class="k5-ti">'+ic('mic')+'</span><span><b>Show '+esc(KTL())+'</b><small>'+(KS.show.st==='sent'?'Sent!':'1 to do')+'</small></span>'+(KS.show.st==='sent'?ic('chevron-right'):'<em class="k5-badge">1</em>')+'</a>'+
   '<a class="k5-tile" href="#kids/learn"><span class="k5-ti">'+ic('music')+'</span><span><b>My music</b><small>3 songs · Lesson 4</small></span>'+ic('chevron-right')+'</a></div>'+
  '<p class="k5-note">'+ic('eye')+esc(KTL())+' can see what you play. Your grown-up sees which days.</p>'+
  '<div class="k5-foot"><a class="k5-worry" href="#kids/help">'+ic('shield')+'Is something wrong? Tell us.</a><span>'+ic('users')+'Fees and forms? <b>Ask your grown-up.</b></span></div></div>')};

/* Practise: play with the music, or tell us how long you played */
kPlay=function(){const on=KS.playOn,secs=KS.secs||0,goal=300,mins=[5,10,15,20];
 kShell('practise','Practise','<div class="k5-two">'+'<section class="k5-card k5-play'+(on?' on':'')+'">'+k5Title(KS.finished?'You did it!':on?'Keep going…':'Play with the music','5 minutes is perfect.')+
  '<div class="kd-ring" style="--p:'+Math.min(100,Math.round(secs/goal*100))+'"><b id="ksec">'+Math.floor(secs/60)+':'+String(secs%60).padStart(2,'0')+'</b></div>'+
  '<div class="k5-btns">'+(KS.finished?'<a class="k5-go" href="#kids/home">'+ic('house')+'Back home</a>':'<button class="k5-go" data-kplay>'+ic(on?'pause':'play')+(on?'Pause':secs?'Keep playing':'Start')+'</button>')+(on?'<button class="k5-sec" data-kdone>'+ic('check')+'I’m done</button>':'')+'</div></section>'+
  '<section class="k5-card">'+k5Title('How long did you play?','Played without the timer? Tell us here.')+
   '<div class="k5-seg">'+['Today','Yesterday'].map(d=>'<button class="'+((KS.logDay||'Today')===d?'on':'')+'" data-klogday="'+d+'">'+d+'</button>').join('')+'</div>'+
   '<div class="k5-mins">'+mins.map(m=>'<button class="'+(KS.log===m?'on':'')+'" data-klog="'+m+'"><b>'+m+'</b><small>minutes</small></button>').join('')+'</div>'+
   '<button class="k5-go wide" data-klogsave'+(KS.log?'':' disabled')+'>'+ic('check')+'Save</button><p class="k5-note">'+ic('eye')+'Your grown-up sees the days, not the minutes.</p></section></div>'+
  (KS.moment?'<div class="kd-moment" role="dialog" aria-label="Well done"><div>'+kIll('celebrate','sm')+'<h2>5 days this month!</h2><p>That’s a lot of playing.</p><button class="k5-go" data-kmoment>Yay!</button></div></div>':''))};

/* Learn: my music + lessons */
const K5SONGS=[['Steady beat',()=>KTL()+' plays it first',[1,1,1],'Concert'],['Fast and slow',()=>'Show '+KTL()+' next',[1,1,0]],['Loud and soft',()=>'New this week',[1,0,0]]];
const K5LES=['Hello, drums','Holding the sticks','Steady beat','Loud and soft','Fast and slow','Rests','Your first fill','Play it for the class'];
function kLearn(){kShell('learn','Learn','<div class="k5-learn">'+k5Title('My music','Listen, then play along.')+
 '<div class="k5-two"><div><div class="k5-songs">'+K5SONGS.map((s,i)=>'<div class="k5-song"><button class="k5-pb big" data-ksong="'+i+'" aria-label="Play '+esc(s[0])+'">'+ic(KS.song===i?'pause':'play')+'</button><span><b>'+esc(s[0])+'</b><small>'+esc(s[1]())+'</small><span class="k5-steps">'+[['music','Learn it'],['mic','Show '+KTL()],['flame','Keep it warm']].map((x,j)=>'<i class="'+(s[2][j]?'on':'')+'" title="'+esc(x[1])+'">'+ic(x[0])+'</i>').join('')+'</span></span>'+(s[3]?'<em class="k5-tag">'+ic('star')+s[3]+'</em>':'')+'</div>').join('')+'</div>'+
 '<p class="k5-note">'+ic('music')+'Learn it · show '+esc(KTL())+' · keep it warm</p>'+
 '<a class="k5-tile hl" href="#kids/show"><span class="k5-ti">'+ic('mic')+'</span><span><b>Show '+esc(KTL())+' your beat</b><small>'+(KS.show.st==='sent'?'Sent! He will listen.':'Record it and send it. 1 to do.')+'</small></span>'+ic('chevron-right')+'</a></div>'+
 '<section class="k5-card"><h2 class="k5-h2">Lessons</h2><ol class="k5-les">'+K5LES.map((t,i)=>{const st=i<3?'done':i===3?'now':'';return '<li class="'+st+'">'+(st==='done'||st==='now'?'<a href="#kids/lesson/'+(i+1)+'">':'<span>')+'<i>'+(st==='done'?ic('check'):i+1)+'</i><b>'+esc(t)+'</b>'+(st==='now'?'<em>Next</em>':'')+(st?'</a>':'</span>')+'</li>'}).join('')+'</ol></section></div></div>')}
function kLesson5(i){const t=K5LES[i-1]||K5LES[3],f=KS.feel[i];
 $('#app').innerHTML='<div class="cl kf k5 k5-lesson'+(KS.big?' big':'')+'"><header class="k5-lh"><a class="k5-round" href="#kids/learn" aria-label="Back">'+ic('chevron-left')+'</a><span>Lesson '+i+' of '+K5LES.length+'</span><a class="k5-round" href="#kids/learn" aria-label="Close">'+ic('x')+'</a></header>'+
  '<main class="k5-lm">'+k5Title(t)+'<button class="k5-video" data-kmsg aria-label="Play the lesson">'+'<span class="k5-pb huge">'+ic(KS.msg?'pause':'play')+'</span><em>2:10</em></button>'+
  '<h2 class="k5-q">How did it go?</h2><div class="k5-feel">'+[['smile','Got it'],['meh','Mostly'],['frown','Lost']].map(x=>'<button class="'+(f===x[1]?'on':'')+'" data-kfeel="'+i+'|'+x[1]+'">'+ic(x[0])+'<b>'+x[1]+'</b></button>').join('')+'</div>'+
  (f&&f!=='Got it'?'<div class="k5-hint">'+ic('lightbulb')+'<span><b>Hint: tap the middle of the drum for loud, the edge for soft.</b><small>Hints help you think. They never give the answer.</small></span></div>':'')+
  (f==='Lost'?'<p class="k5-note">'+ic('heart')+'That’s fine. '+esc(KTL())+' will go over it with you in class.</p>':'')+
  '<a class="k5-next'+(f?'':' off')+'" href="#kids/'+(i<K5LES.length?'lesson/'+(i+1):'learn')+'">Next lesson'+ic('chevron-right')+'</a></main></div>'}

/* Classes: the approved class card on top, then the week (from the class rebuild) */
const kClass3=kClass;kClass=function(){kClass3();const n=kSleeps(),k=KCLS(),m=document.querySelector('.kf-main .k3');if(!m)return;
 const today=n&&n.d===0,inst=courseOf(k).toLowerCase(),online=k.mode&&k.mode!=='onsite';
 const top=m.querySelector('.k3-top');if(top)top.outerHTML='<div class="k5-two">'+'<section class="k5-card k5-classcard">'+k5Title(today?'Today is '+inst+' day.':'My class',today?'':n?pl(n.d,'sleep')+' until class.':'')+
  '<div class="k5-cc"><span class="k5-pill">'+ic(online?'video':'map-pin')+(online?'Online':'At MAM')+'</span><small>'+(n?kDay(n.s).toUpperCase()+' · '+hh(n.s.hour)+(online?'':' · '+esc(k.room).toUpperCase()):'')+'</small><h2>'+esc(KTL())+(today?' is waiting for you':' will see you then')+'</h2><p>Doors open 15 minutes before.</p>'+
  (today?'<button class="k5-go wide" data-ktoast="'+esc('Mr Ade knows you’re here')+'">'+ic('hand')+'I’m here</button>':kSleepRow(n||{d:0}))+'</div>'+
  '<p class="k5-cant">'+ic('calendar-x')+'Can’t come? Ask your grown-up.</p></section>'+
  '<section class="k5-card k5-bring">'+'<h2 class="k5-h2">Bring</h2><div class="kd-bring"><span>'+ic('id-card')+'My card</span><span>'+ic('drum')+'My sticks</span><span>'+ic('cup-soda')+'Water</span></div><div class="k3-t"><span class="k3-tav">'+esc(k.teacher.replace(/^(Mrs|Mr|Ms) /,'').split(' ').map(x=>x[0]).join(''))+'</span><span><b>'+esc(k.teacher)+'</b><small>your teacher</small></span></div></section></div>'};

/* More (the Me drawer from the design, as a page) */
function kMore(){const k=KCLS(),fm=(typeof famById==='function'&&KID.fam)?famById(KID.fam):null,g=fm?fm.guardian:'My grown-ups',sw=(on,attr)=>'<button class="k5-sw'+(on?' on':'')+'" '+attr+' role="switch" aria-checked="'+on+'"><i></i></button>';
 const row=(icn,b,s,right,href)=>(href?'<a class="k5-row" href="'+href+'">':'<div class="k5-row">')+'<span class="k5-ti">'+ic(icn)+'</span><span><b>'+b+'</b>'+(s?'<small>'+s+'</small>':'')+'</span>'+(right||'')+(href?'</a>':'</div>');
 kShell('more','More','<div class="k5-more"><header class="k5-me"><span class="k5-avbig">'+esc(KID.name.split(' ').map(x=>x[0]).join(''))+'</span><span><h1>'+esc(KID.name)+'</h1><span class="k5-num">MAM number <b>'+'JE/MAM/26/'+String(KID.id).replace(/\D/g,'').padStart(3,'0')+'</b></span></span>'+'</header>'+
  '<div class="k5-two"><div><h3 class="k5-lbl">Me</h3><div class="k5-grp">'+row('drum',esc(k.name),KLV[KS.lv]+' · '+esc(k.teacher),ic('chevron-right'),'#kids/journey')+row('users',esc(g),'My grown-ups')+'</div>'+
  '<h3 class="k5-lbl">My things</h3><div class="k5-grp">'+row('mic','My recordings','','<em>12</em>'+ic('chevron-right'),'#kids/show')+row('music','My songs','','<em>3</em>'+ic('chevron-right'),'#kids/learn')+row('award','My certificates','','<em>1</em>'+ic('chevron-right'),'#kids/journey')+row('sparkles','Space','See what everyone is playing',ic('chevron-right'),'#kids/space')+'</div></div>'+
  '<div><h3 class="k5-lbl">How it works for me</h3><div class="k5-grp">'+row('type','Bigger words','',sw(KS.big,'data-kbig'))+row('volume-2','Read things to me','',sw(KS.voice,'data-kvoice'))+'</div>'+
  '<h3 class="k5-lbl">Keeping safe</h3><div class="k5-grp">'+row('eye','Who can see my things',esc(KTL())+' and your grown-up',ic('chevron-right'))+row('shield','Is something wrong?','',ic('chevron-right'),'#kids/help')+'</div>'+
  '<p class="k5-note">'+ic('users')+'To change your name or picture, ask your grown-up.</p></div></div></div>')}

/* Journey, as designed */
kJourney=function(){const k=KCLS(),lv=KS.lv,inst=courseOf(k).toLowerCase();
 kShell('journey','My journey','<div class="k5-jr">'+'<div class="k5-two"><div>'+k5Title('My '+inst+' journey','You are '+(/^[AEIOU]/.test(KLV[lv])?'an ':'a ')+KLV[lv]+'.')+
  '<ol class="k5-lv">'+KLV.map((l,i)=>'<li class="'+(i<lv?'done':i===lv?'now':'')+'"><i>'+(i<lv?ic('check'):i===lv?ic('footprints'):'')+'</i><span><b>'+l+'</b><small>'+(i<lv?'Done · certificate':i===lv?'3 more lessons':'')+'</small></span></li>').join('')+'</ol></div>'+
  '<div class="k5-side">'+kIll('journey','sm')+'<section class="k5-card k5-cert">'+ic('award')+'<span><b>Starter certificate</b><small>Yours since 14 Nov</small></span></section><p class="k5-note">'+ic('heart')+'This is your own journey. Nobody else is on it.</p></div></div></div>')};

/* Help, as designed */
kHelp=function(){const k=KCLS();
 kShell('help','Is something wrong?','<div class="k5-help">'+(KS.worry?'<section class="k5-card k5-thanks">'+ic('heart')+'<h1>Thank you for telling us.</h1><p>Ms Kemi Okoro keeps children safe at MAM. She will talk to you and your grown-up soon. You did the right thing.</p><a class="k5-go" href="#kids/home">'+ic('house')+'Back home</a></section>':
  k5Title('Is something wrong?','You can tell us.','Is something wrong? You can tell us. You will not be in trouble. A kind grown-up at MAM will listen.')+'<p class="k5-calm">You will <b>not</b> be in trouble. A kind grown-up at MAM will listen.</p>'+
  '<div class="k5-help-g">'+[['shield','Tell someone at MAM','The person who keeps children safe'],['smile','Tell '+KTL(),'Your teacher'],['house','Talk to my grown-up','At home']].map(o=>'<button class="k5-tile" data-kworry="'+esc(o[0]==='house'?'Wants to talk to their grown-up':o[1])+'"><span class="k5-ti">'+ic(o[0])+'</span><span><b>'+esc(o[1])+'</b><small>'+esc(o[2])+'</small></span>'+ic('chevron-right')+'</button>').join('')+'</div>'+
  '<button class="k5-say" data-krec-worry>'+ic('mic')+'<span><b>Say it out loud</b><small>Record what happened</small></span></button><p class="k5-note">'+ic('lock')+'Only the people who keep children safe will read it.</p>')+'</div>')};

const renderK5=_render;_render=function(){const [a,b,c]=location.hash.slice(1).split('/');if(a!=='kids')return renderK5();
 if(b==='practise'||b==='play')return kPlay();if(b==='learn'||b==='music')return kLearn();if(b==='lesson')return kLesson5(+c||4);if(b==='more')return kMore();if(b==='done'||b==='chest')return kHome();
 return renderK5()};
window.addEventListener('click',e=>{const t=e.target.closest('[data-klog],[data-klogday],[data-klogsave],[data-kfeel],[data-kbig],[data-kvoice],[data-ktoast],[data-krec-worry]');if(!t||portalOf()!=='kids')return;e.preventDefault();e.stopImmediatePropagation();const d=t.dataset;
 if(d.klog){KS.log=+d.klog;return keepScroll(render)}if(d.klogday){KS.logDay=d.klogday;return keepScroll(render)}
 if(t.hasAttribute('data-klogsave')){if(!KS.log)return;const ti=(NOW.getDay()+6)%7,i=KS.logDay==='Yesterday'?(ti+6)%7:ti;KS.week[i]=1;KS.log=null;render();return toast('Saved. Well done!')}
 if(d.kfeel){const [i,f]=d.kfeel.split('|');KS.feel[i]=f;return keepScroll(render)}
 if(t.hasAttribute('data-kbig')){KS.big=!KS.big;return keepScroll(render)}if(t.hasAttribute('data-kvoice')){KS.voice=!KS.voice;return keepScroll(render)}
 if(d.ktoast){return toast(d.ktoast)}
 if(t.hasAttribute('data-krec-worry')){KS.worry='Recorded a voice message';if(typeof CASES!=='undefined')CASES.unshift({id:'cs'+Date.now(),who:KID.name,what:'Left a voice message through the children’s portal',level:'Medium',st:'open',at:new Date(NOW),by:'Children’s portal',lead:'Kemi Okoro'});return keepScroll(render)}},true);
