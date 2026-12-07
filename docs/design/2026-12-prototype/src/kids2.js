/* ── Children's portal, desktop rebuild (7 Dec).
   A seven-year-old shouldn't sit inside the office's console: no search box, no ⌘K, no breadcrumbs.
   The kids' portal gets its own frame — a playroom top bar with four big places to go, and a bottom
   tab bar on phones — and every page fills the width with two clear halves instead of a grey slab. ── */
/* one row, five places, the same on every screen: a 7-year-old shouldn't have to read two menus */
const KNAV=[['home','Learn','map'],['class','My class','school'],['journey','Me','smile']];
function kFrame(page,inner){const lv=LEVELS[kLevel()],due=KS.show.st!=='sent',lab=x=>typeof x[1]==='function'?x[1]():x[1];
 const tab=x=>'<a class="kf-tab'+(page===x[0]||(x[0]==='class'&&(page==='space'||page.startsWith('classroom')))||(x[0]==='home'&&['play','show'].includes(page))||(x[0]==='journey'&&page==='music')?' on':'')+'" href="#kids/'+x[0]+'"'+(page===x[0]?' aria-current="page"':'')+'>'+ic(x[2])+'<span>'+esc(lab(x))+'</span>'+(x[0]==='show'&&due?'<i class="kf-dot" aria-label="1 to do"></i>':'')+'</a>';
 $('#app').innerHTML='<div class="cl kf">'+
  '<header class="kf-top"><a class="kf-logo" href="#kids/home" aria-label="Home"><span class="kf-av">'+esc(KID.first[0])+'</span><b>'+esc(KID.first)+'</b></a>'+
  '<nav class="kf-tabs" aria-label="Main">'+KNAV.map(tab).join('')+'</nav>'+
  '<a class="kf-stars'+(page==='journey'?' on':'')+'" href="#kids/journey" aria-label="My journey: '+KS.stars+' stars, '+lv[0]+'">'+ic('star')+'<b>'+KS.stars+'</b><span>'+esc(lv[0])+'</span></a>'+
  '<a class="kf-help'+(page==='help'?' on':'')+'" href="#kids/help">'+ic('shield')+'<span>Something wrong?</span></a>'+
  '<button class="kf-grown" data-ddo="view" aria-label="Switch view (grown-ups)">'+ic('users')+'</button></header>'+
  
  '<main class="kf-main">'+inner+'</main>'+
  '<nav class="kf-bottom" aria-label="Main">'+KNAV.map(tab).join('')+'</nav>'+
  '<div class="toast" id="toast" role="status">'+ic('circle-check')+'<span id="tmsg"></span><button id="tundo" hidden>Undo</button></div></div>'}
const shellKF=shell;shell=function(page,crumbs,inner,opts){if(portalOf()!=='kids')return shellKF(page,crumbs,inner,opts);kFrame(page,inner)};

const kDay=s=>({Sat:'Saturday',Sun:'Sunday',Mon:'Monday',Tue:'Tuesday',Wed:'Wednesday',Thu:'Thursday',Fri:'Friday'})[DAYS[s.day]]||DAYS[s.day];
const kWeek=(big)=>{const days=['M','T','W','T','F','S','S'],ti=(NOW.getDay()+6)%7;return '<div class="k2-week'+(big?' big':'')+'">'+days.map((d,i)=>'<span class="'+(KS.week[i]?'on ':'')+(i===ti?'today':'')+'"><i>'+(KS.week[i]?ic('check'):'')+'</i><em>'+d+'</em></span>').join('')+'</div>'};
const kSleepRow=n=>'<div class="k2-sleeps">'+Array.from({length:Math.min(n.d,7)},()=>'<i>'+ic('moon')+'</i>').join('')+'<i class="day">'+ic('drum')+'</i></div>';

kHome=function(){const n=kSleeps(),ti=(NOW.getDay()+6)%7,played=KS.week.filter(Boolean).length,lv=LEVELS[kLevel()],today=KS.week[ti];
 kShell('home','Home','<div class="k2-home">'+
  '<section class="k2-hero"><div class="k2-hi"><h1>Hello, '+esc(KID.first)+'!</h1><p>'+(today?'You played today. Well done!':'Shall we play today?')+'</p>'+kRead('Hello '+KID.first+'. '+(today?'You played today. Well done!':'Shall we play today?'))+'</div>'+
   '<div class="k2-wk"><b>My week · '+pl(played,'day')+'</b>'+kWeek(1)+'</div>'+
   '<a class="kd-big k2-go" href="#kids/play">'+ic('play')+(today?'Play again':'Play')+'</a><span class="k2-deco" aria-hidden="true">'+ic('drum')+'</span></section>'+
  '<div class="k2-side">'+
   '<section class="k2-msg"><button class="kd-pbtn" data-kmsg aria-label="Play '+esc(KTL())+'’s message">'+ic(KS.msg?'pause':'play')+'</button><span><small>A message for you</small><b>'+esc(KTL())+' heard your beat</b><span class="kd-wave">'+Array.from({length:24},(_,i)=>'<i style="height:'+(6+((i*7)%9)*3)+'px"'+(KS.msg&&i<10?' class="on"':'')+'></i>').join('')+'</span></span></section>'+
   (n?'<a class="k2-class" href="#kids/class"><small>My class</small><b>'+(n.d===0?'Today!':kDay(n.s))+'</b><span>'+(n.d===0?'':pl(n.d,'sleep')+' · ')+esc(n.s.room)+'</span>'+kSleepRow(n)+'</a>':'')+
  '</div>'+
  '<div class="k2-tiles"><a class="k2-tile y" href="#kids/show"><span class="ic">'+ic('mic')+'</span><span><b>Show '+esc(KTL())+'</b><small>'+(KS.show.st==='sent'?'Sent!':'1 to do')+'</small></span></a>'+
   '<a class="k2-tile b" href="#kids/music"><span class="ic">'+ic('music')+'</span><span><b>My music</b><small>3 songs</small></span></a>'+
   '<a class="k2-tile g" href="#kids/journey"><span class="ic">'+ic(lv[1])+'</span><span><b>My stars</b><small>'+KS.stars+' · '+esc(lv[0])+'</small></span></a></div>'+
  '<footer class="k2-foot"><span>'+ic('heart')+esc(KTL())+' listens to what you send. Your grown-up sees your ticks.</span><span>'+ic('users')+'Fees and forms? <b>Ask your grown-up.</b></span></footer></div>')};

kPlay=function(){const on=KS.playOn,secs=KS.secs||0,goal=300,songs=['Rock groove no. 4','Steady beat'];
 kShell('play','Play','<div class="k2-two"><section class="k2-stage'+(on?' on':'')+'"><h1>'+(KS.finished?'You did it!':on?'Keep going…':'Ready to play?')+'</h1><p>'+(KS.finished?'That’s today kept. '+esc(KTL())+' will be pleased.':'Play your beat along with the music. 5 minutes is perfect.')+'</p>'+
  '<div class="kd-ring" style="--p:'+Math.min(100,Math.round(secs/goal*100))+'"><b id="ksec">'+Math.floor(secs/60)+':'+String(secs%60).padStart(2,'0')+'</b></div>'+
  '<div class="k2-btns">'+(KS.finished?'<a class="kd-big" href="#kids/home">'+ic('house')+'Back home</a>':'<button class="kd-big" data-kplay>'+ic(on?'pause':'play')+(on?'Pause':secs?'Keep playing':'Start')+'</button>')+(on?'<button class="kd-small" data-kdone>'+ic('check')+'I’m done</button>':'')+'</div>'+kRead(KS.finished?'You did it! That is today kept.':'Ready to play? Press start and play your beat along with the music.')+'</section>'+
  '<aside class="k2-aside"><section class="k2-card"><small>Today’s music</small><div class="kd-song"><button class="kd-pbtn" data-ksong="0" aria-label="Play '+songs[0]+'">'+ic(KS.song===0?'pause':'play')+'</button><span><b>'+songs[0]+'</b><small>The showcase song</small></span></div></section>'+
  '<section class="k2-card y"><small>'+esc(KTL())+'’s tip</small><p class="k2-tip">Count 1, 2, 3, 4 out loud. Keep your sticks low and bouncy.</p></section>'+
  '<section class="k2-card"><small>My week</small>'+kWeek()+'</section></aside></div>'+
  (KS.moment?'<div class="kd-moment" role="dialog" aria-label="Milestone"><div><span class="kd-medal">'+ic('star')+'</span><h2>5 days this month!</h2><p>You earned a star sticker.</p><button class="kd-big" data-kmoment>'+ic('sparkles')+'Yay!</button></div></div>':''))};

kShow=function(){const st=KS.show.st,step=st==='idle'||st==='rec'?0:st==='have'?1:2;
 kShell('show','Show '+KTL(),'<div class="k2-two"><section class="k2-stage"><h1>'+(st==='sent'?'Sent to '+esc(KTL())+'!':st==='have'?'Listen. Is it good?':st==='rec'?'Recording…':'Show '+esc(KTL())+' your beat')+'</h1><p>'+(st==='sent'?'He will listen and send you a message.':st==='have'?'You can try again as many times as you like.':st==='rec'?'Play now. Tap stop when you finish.':'Press the big button, then play.')+'</p>'+
  (st==='idle'?'<button class="kd-mic" data-krec aria-label="Record">'+ic('mic')+'</button>':st==='rec'?'<button class="kd-mic rec" data-kstop aria-label="Stop">'+ic('square')+'</button>':st==='have'?'<div class="kd-take"><button class="kd-pbtn" data-ktake aria-label="Listen">'+ic(KS.takeOn?'pause':'play')+'</button><span class="kd-wave big">'+Array.from({length:30},(_,i)=>'<i style="height:'+(8+((i*5)%9)*4)+'px"></i>').join('')+'</span></div><div class="k2-btns"><button class="kd-small" data-kagain>'+ic('rotate-ccw')+'Try again</button><button class="kd-big" data-ksend>'+ic('send')+'Send</button></div>':'<span class="kd-medal">'+ic('check')+'</span><a class="kd-big" href="#kids/home">'+ic('house')+'Back home</a>')+
  kRead(st==='sent'?'Sent! Your teacher will listen and send you a message.':'Show your teacher your beat. Press the big button, then play.')+'</section>'+
  '<aside class="k2-aside"><section class="k2-card"><small>Three steps</small><ol class="k2-steps">'+[['mic','Record your beat'],['headphones','Listen to it'],['send','Send it to '+KTL()]].map((s,i)=>'<li class="'+(i<step?'done':i===step?'now':'')+'"><span>'+ic(i<step?'check':s[0])+'</span>'+esc(s[1])+'</li>').join('')+'</ol></section>'+
  '<section class="k2-card y"><small>Last time '+esc(KTL())+' said</small><p class="k2-tip">“Great steady beat! Try the fill a little slower.”</p></section>'+
  '<p class="k2-lock">'+ic('lock')+'Only '+esc(KTL())+' and your grown-up hear this.</p></aside></div>')};

kClass=function(){const n=kSleeps(),k=KCLS();
 kShell('class','My class','<div class="k2-two"><section class="k2-stage dark"><small>My class</small><h1>'+(n&&n.d===0?'Class is today!':n?pl(n.d,'sleep')+' to go':'My class')+'</h1>'+(n?'<p>'+kDay(n.s)+' '+n.s.date.getDate()+' '+n.s.date.toLocaleDateString('en-GB',{month:'long'})+' at '+hh(n.s.hour)+'</p>'+kSleepRow(n):'')+kRead('Class is in '+(n?n.d:'a few')+' sleeps. Bring your card, your sticks and some water.')+'</section>'+
  '<aside class="k2-aside"><section class="k2-card"><ul class="kd-list">'+
   '<li>'+ic('door-open')+'<span><b>'+esc(k.room)+'</b><small>at MAM Academy</small></span></li><li>'+ic('smile')+'<span><b>'+esc(k.teacher)+'</b><small>your teacher</small></span></li></ul></section>'+
  '<section class="k2-card y"><small>Bring</small><div class="kd-bring"><span>'+ic('id-card')+'My card</span><span>'+ic('drum')+'My sticks</span><span>'+ic('cup-soda')+'Water</span></div></section></aside></div>')};

kMusic=function(){const songs=[['Rock groove no. 4','The showcase song',3,'y'],['Steady beat','Warm-up',3,'b'],['Rain on the roof','New this week',1,'g']];
 kShell('music','My music','<div class="k2-head"><h1>My music</h1>'+kRead('My music. Three songs. Press play to listen.')+'</div><div class="k2-songs">'+songs.map((s,i)=>'<section class="k2-song '+s[3]+(KS.song===i?' on':'')+'"><button class="kd-pbtn" data-ksong="'+i+'" aria-label="Play '+esc(s[0])+'">'+ic(KS.song===i?'pause':'play')+'</button><b>'+esc(s[0])+'</b><small>'+esc(s[1])+'</small><span class="kd-stars">'+[0,1,2].map(j=>ic('star','s'+(j<s[2]?' on':''))).join('')+'</span></section>').join('')+'</div>')};

kJourney=function(){const lv=kLevel(),toNext=(lv+1)*12-KS.stars,pct=Math.round((KS.stars-lv*12)/12*100);
 kShell('journey','My journey','<div class="k2-head"><h1>My journey</h1>'+kRead('You have '+KS.stars+' stars. You are a '+LEVELS[lv][0]+'.')+'</div>'+
  '<section class="k2-jhero"><span class="k2-jbig">'+ic('star')+KS.stars+'</span><div><b>You are '+(/^[AEIOU]/.test(LEVELS[lv][0])?'an ':'a ')+LEVELS[lv][0]+'</b><p>'+(lv<LEVELS.length-1?toNext+' more '+(toNext===1?'star':'stars')+' to '+LEVELS[lv+1][0]:'You are a Grand Master!')+'</p><div class="k2-bar"><i style="width:'+pct+'%"></i></div></div></section>'+
  '<ol class="k2-path">'+LEVELS.map((l,i)=>'<li class="'+(i<lv?'done':i===lv?'now':'')+'"><span>'+ic(i<lv?'check':l[1])+'</span><b>'+l[0]+'</b><small>'+(i===lv?'You are here':i*12+' stars')+'</small></li>').join('')+'</ol>')};

kHelp=function(){const opts=[['frown','I feel sad or worried'],['user-x','Someone was unkind to me'],['bandage','I got hurt'],['message-circle','Something else']];
 kShell('help','Is something wrong?','<div class="k2-help">'+(KS.worry?'<section class="k2-stage"><span class="kd-medal">'+ic('heart')+'</span><h1>Thank you for telling us.</h1><p>Ms Kemi Okoro looks after children at MAM. She will talk to you and your grown-up soon. You did the right thing.</p><a class="kd-big" href="#kids/home">'+ic('house')+'Back home</a></section>':
  '<div class="k2-head"><h1>Is something wrong?</h1>'+kRead('Is something wrong? You can tell us anything. A grown-up at MAM will help.')+'</div><p class="k2-sub">You can tell us anything. A grown-up at MAM will help.</p><div class="k2-worries">'+opts.map(o=>'<button data-kworry="'+esc(o[1])+'">'+ic(o[0])+'<b>'+esc(o[1])+'</b></button>').join('')+'</div><p class="k2-lock">'+ic('phone')+'If you are in danger now, tell a grown-up near you straight away.</p>')+'</div>')};
/* Space and Classwork keep the kids' frame: the community renders inside it, not in its own full-page chrome */
const renderKF=_render;_render=function(){const [a,b]=location.hash.slice(1).split('/');renderKF();
 if(a==='kids'&&b==='space'&&!document.querySelector('.cl.kf')){const root=$('#app').firstElementChild;if(!root)return;root.querySelectorAll('#toast').forEach(t=>t.remove());const html=root.innerHTML;kFrame('space','<div class="'+root.className+' kf-space">'+html+'</div>')}};
