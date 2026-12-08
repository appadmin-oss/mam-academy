/* ── MAM Space, rebuilt on NGG Community v3 (src/modules/community3): a sidebar with New post, search, your feed
   (Home · Unread · Mentions · Questions · Saved · My posts), your channels (they follow your classes) and tools;
   a feed of typed posts (Ask · Show my playing · Poll · Announcement) with reactions and threads; the thread opens
   beside the feed on a desktop and over it on a phone. From Circle: a "Start here" channel and labels members
   understand. Quietly moderated; children see no public counts and reply with reactions only. ── */
const SX_REACT=['👏','❤️','🔥','💡','🎉','🙌'];
const SX_KIND={question:['Question','circle-help','#FDF1D6','#6B4B00'],work:['Show my playing','music','#E5EFE7','#1D4F2A'],poll:['Poll','chart-bar','#ECEEFB','#2A3F9E'],announce:['Announcement','megaphone','#211A13','#fff']};
const SX_CH=[
 {slug:'start',name:'Start here',icon:'hand',color:'#F2A93B',desc:'New to the Space? Say hello and read how it works.'},
 {slug:'news',name:'Announcements',icon:'megaphone',color:'#211A13',desc:'From the academy. Only staff post here.',staff:1},
 {slug:'piano',name:'Piano',icon:'piano',color:'#3B5BDB',desc:'Everyone learning piano at MAM.',inst:'Piano'},
 {slug:'guitar',name:'Guitar',icon:'guitar',color:'#C2410C',desc:'Everyone learning guitar at MAM.',inst:'Guitar'},
 {slug:'voice',name:'Voice',icon:'mic-vocal',color:'#BE185D',desc:'Singers, solo and ensemble.',inst:'Voice'},
 {slug:'drums',name:'Drums',icon:'drum',color:'#0F766E',desc:'Grooves, fills and everything with sticks.',inst:'Drums'},
 {slug:'strings',name:'Strings',icon:'music-2',color:'#7C3AED',desc:'Violin, viola and cello.',inst:'Violin'},
 {slug:'theory',name:'Theory',icon:'book-open',color:'#475569',desc:'Questions about reading and writing music.',inst:'Theory'},
 {slug:'showcase',name:'Showcase',icon:'star',color:'#B45309',desc:'Finished pieces you’re proud of.'},
 {slug:'practice',name:'Practice wall',icon:'timer',color:'#15803D',desc:'What you practised today, however small.'}];
const SX={view:'home',filter:'all',ch:null,q:'',open:null,sheet:false,saved:{c3:1},read:{},react:{},car:0,quote:null,mod:false};
const SXP=[
 {id:'x1',ch:'news',kind:'announce',by:'MAM Academy',role:'office',at:D.d(-3),pinned:true,text:'The December showcase is on Saturday 12 December, 15:00, in the Hall. Performers by 14:15 at the side door. Families welcome.',reacts:{'🎉':14,'👏':9},replies:[{by:'Kemi Adebayo',t:'Can’t wait!'}]},
 {id:'x2',ch:'piano',kind:'work',by:'Mrs Adaeze Nnaji',role:'teacher',at:D.d(-1),text:'Challenge of the week: play any scale as slowly as you can, and keep it even. Post yours in your channel.',media:{kind:'audio',dur:'0:40'},reacts:{'👏':11,'🔥':3},replies:[]},
 {id:'x3',ch:'guitar',kind:'work',by:'Aisha Bello',at:D.d(0),ask:'Is bar 12 steady now?',text:'First time playing Romanza all the way through!',media:{kind:'audio',dur:'1:05'},reacts:{'👏':6,'❤️':4,'🔥':2},replies:[{by:'Mr Femi Ojo',role:'teacher',at:'0:24',t:'Bar 12 is much steadier. Keep this tempo.',replies:[{by:'Aisha Bello',t:'Thank you sir!'}]},{by:'Mr Femi Ojo',role:'teacher',at:'0:51',t:'That ending is lovely.'},{by:'Tolu Adebayo',t:'Teach me the bar 12 bit 😅'}]},
 {id:'x4',ch:'drums',kind:'work',by:'Femi Bakare',kid:true,at:D.d(0),text:'My first fill!',media:{kind:'audio',dur:'0:18'},reacts:{'👏':8,'🙌':3},replies:[]},
 {id:'x5',ch:'piano',kind:'question',by:'Obi Nwachukwu',at:D.d(-2),text:'Does anyone else find hands together really hard at first?',reacts:{'💡':2},replies:[{by:'Mrs Adaeze Nnaji',role:'teacher',t:'Everyone does. Slow it right down, one bar at a time.',best:true},{by:'Mariam Sani',t:'Yes! It gets easier, promise.'}]},
 {id:'x6',ch:'voice',kind:'work',by:'Kemi Adebayo',at:D.d(-1),text:'Practising “O Holy Night” for the showcase.',media:{kind:'audio',dur:'1:31'},reacts:{'❤️':7,'👏':5},replies:[]},
 {id:'x7',ch:'guitar',kind:'poll',by:'Mr Femi Ojo',role:'teacher',at:D.d(-2),text:'What should the Guitar ensemble play next term?',poll:[['Spanish Romance',6],['Greensleeves',4],['A Beatles medley',9]],voted:null,reacts:{},replies:[]},
 {id:'x8',ch:'practice',kind:'work',by:'Tolu Adebayo',at:D.d(-1),text:'20 minutes today. Scale twice, slowly, like Mr Ojo said.',reacts:{'👏':3},replies:[]},
 {id:'x9',ch:'start',kind:'question',by:'Ese Ighodalo',at:D.d(-4),text:'Hi everyone, I just started Piano 1. Where do I post my practice?',reacts:{'🙌':4},replies:[{by:'MAM Academy',role:'office',t:'Welcome Ese! The Practice wall is for that, and your class has its own Stream for homework.',best:true}]},
 {id:'x10',ch:'showcase',kind:'work',pick:'Mrs Adaeze Nnaji',by:'Zainab Hassan',at:D.d(-5),text:'Clementi Sonatina, first movement. Finished!',media:{kind:'video',dur:'2:48'},reacts:{'🔥':10,'👏':12,'🎉':4},replies:[{by:'Ngozi Eze',t:'So clean!!'}]},
 {id:'x12',ch:'piano',kind:'work',by:'Seyi Bello',at:D.d(0),along:'x2',text:'My slowest C major. 40 beats a minute!',media:{kind:'audio',dur:'0:55'},reacts:{'👏':4},replies:[]},
 {id:'x11',ch:'theory',kind:'question',by:'Seyi Bello',at:D.d(-3),text:'What’s the difference between a perfect and a plagal cadence?',reacts:{},replies:[{by:'Mrs Adaeze Nnaji',role:'teacher',t:'Perfect is V to I, it sounds finished. Plagal is IV to I, the “Amen” at the end of a hymn.',best:true}]}];
SXP.forEach(p=>{p.reacts=p.reacts||{}});
const sxRole=()=>spxRole(),sxStaff=()=>spxMod(),sxKid=()=>portalOf()==='kids',sxMe=()=>cmMe();
function sxMyCh(){const r=sxRole(),k=portalOf();if(r==='admin')return SX_CH;
 const insts=k==='kids'?[courseOf(KCLS())]:k==='teach'?[...new Set(T_CLS.map(courseOf))]:ME_S.classes.map(clsById).filter(Boolean).map(courseOf);
 return SX_CH.filter(c=>!c.inst||insts.includes(c.inst))}
const sxCh=s=>SX_CH.find(c=>c.slug===s);
const sxTile=(c,sz)=>'<span class="sx-tile" style="--t:'+c.color+(sz?';--s:'+sz+'px':'')+'">'+ic(c.icon)+'</span>';
const sxTot=p=>Object.values(p.reacts).reduce((a,b)=>a+b,0)+(SX.react[p.id]?1:0);
const sxReplies=p=>p.replies.reduce((a,r)=>a+1+(r.replies||[]).length,0);
const sxUnread=c=>SX.read[c.slug]?0:SXP.filter(p=>p.ch===c.slug&&p.at>=D.d(-1)&&p.by!==sxMe()).length;
function sxVisible(){const mine=sxMyCh().map(c=>c.slug),me=sxMe(),q=SX.q.trim().toLowerCase();
 let L=SXP.filter(p=>!p.removed&&mine.includes(p.ch)&&(sxStaff()||!p.waiting||p.by===me));
 if(SX.view==='channel')L=L.filter(p=>p.ch===SX.ch);
 if(SX.view==='home'){const f=SX.filter;if(f==='unread')L=L.filter(p=>!SX.read[p.ch]&&p.at>=D.d(-1));if(f==='mentions')L=L.filter(p=>p.replies.some(r=>/@?tolu|@?you/i.test(r.t)&&me===ME_S.name));if(f==='questions')L=L.filter(p=>p.kind==='question');if(f==='saved')L=L.filter(p=>SX.saved[p.id]);if(f==='mine')L=L.filter(p=>p.by===me)}
 if(q)L=L.filter(p=>(p.text+' '+p.by).toLowerCase().includes(q));
 return L.filter(p=>p.pinned).concat(L.filter(p=>!p.pinned).sort((a,b)=>b.at-a.at))}
function sxMedia(p){if(!p.media)return '';const on=SPXS.playing===p.id,m=p.media;
 if(m.kind==='video')return '<button class="sx-vid'+(on?' on':'')+'" data-spplay="'+p.id+'" aria-label="Play the video">'+ic(on?'pause':'play')+'<small>'+m.dur+'</small></button>';
 if(m.kind==='photo')return '<div class="sx-ph">'+ic('image')+'</div>';
 return spMediaRow(p,'Recording')}
const sxSec=t=>{const m=String(t||'').match(/(\d+):(\d{2})/);return m?+m[1]*60+ +m[2]:null};
function sxMarks(p){const all=[];p.replies.forEach(r=>{if(r.at)all.push(r);(r.replies||[]).forEach(x=>{if(x.at)all.push(x)})});const d=sxSec(p.media&&p.media.dur);if(!all.length||!d)return '';
 return '<div class="sx-marks" aria-label="Comments on the recording">'+all.map(r=>'<span class="sx-mk" style="left:'+Math.min(98,sxSec(r.at)/d*100)+'%" title="'+esc(r.at+' · '+r.by+': '+r.t)+'">'+avS(r.by)+'</span>').join('')+'</div>'}
function sxPost(p,full){const k=SX_KIND[p.kind]||null,c=sxCh(p.ch),me=sxMe(),mine=p.by===me,n=sxReplies(p),tot=sxTot(p),staff=sxStaff(),kid=sxKid(),my=SX.react[p.id];
 const best=p.replies.find(r=>r.best);
 return '<article class="sx-p'+(p.pinned?' pin':'')+(SX.open===p.id&&!full?' cur':'')+(full?' full':'')+'"'+(full?'':' data-sxopen="'+p.id+'"')+'>'+
  '<header>'+avS(p.by)+'<span class="sx-pw"><b>'+esc(mine?'You':p.by)+(p.role==='teacher'?'<em>Teacher</em>':p.role==='office'?'<em>MAM</em>':'')+'</b><small>'+(SX.view!=='channel'||full?'<button class="sx-chip" data-sxch="'+c.slug+'">'+esc(c.name)+'</button> · ':'')+D.fd(p.at)+(p.pinned?' · pinned':'')+'</small></span>'+
  (p.pick?'<span class="sx-kind pick">'+ic('award')+'Teacher’s pick</span>':k?'<span class="sx-kind" style="--kb:'+k[2]+';--kf:'+k[3]+'">'+ic(k[1])+k[0]+'</span>':'')+'<button class="ap-btn sm" data-sxmenu="'+p.id+'" aria-label="More">'+ic('ellipsis')+'</button></header>'+
  (p.along&&SXP.find(x=>x.id===p.along)?'<button class="sx-along" data-sxopen="'+p.along+'">'+ic('git-fork')+'Playing along with <b>'+esc(SXP.find(x=>x.id===p.along).by)+'</b></button>':'')+
  '<p class="sx-t">'+esc(p.text)+'</p>'+(p.ask?'<p class="sx-ask">'+ic('ear')+'<span><b>Feedback wanted</b> '+esc(p.ask)+'</span></p>':'')+sxMedia(p)+(full?sxMarks(p):'')+
  (p.poll?'<div class="sx-poll">'+p.poll.map((o,i)=>{const all=p.poll.reduce((a,b)=>a+b[1],0),pc=Math.round(o[1]/Math.max(1,all)*100),show=p.voted!=null||staff;return '<button class="'+(p.voted===i?'on':'')+'" data-sxvote="'+p.id+'|'+i+'"'+(p.voted!=null?' disabled':'')+'><span>'+esc(o[0])+'</span>'+(show?'<b>'+pc+'%</b><i style="width:'+pc+'%"></i>':'')+'</button>'}).join('')+'<small>'+(p.voted!=null||staff?pl(p.poll.reduce((a,b)=>a+b[1],0),'vote')+' · names are never shown':'Vote to see the results')+'</small></div>':'')+
  (p.waiting?'<p class="sq-wait">'+ic('clock')+(staff?'Waiting for you':'A quick look first, then everyone sees it')+'</p>':
  (best&&!full?'<div class="sx-best">'+ic('circle-check')+'<span><b>'+esc(best.by)+'</b> '+esc(best.t)+'</span></div>':'')+
  '<footer class="sx-f"><span class="sx-rx">'+SX_REACT.map(e=>'<button class="'+(my===e?'on':'')+'" data-sxreact="'+p.id+'|'+e+'" aria-label="React '+e+'" aria-pressed="'+(my===e)+'">'+e+'</button>').join('')+'</span>'+
   ((mine||staff)&&tot?'<span class="sx-tot">'+pl(tot,'reaction')+'</span>':'')+'<span class="sp"></span>'+
   (full?'':p.media&&p.media.kind==='audio'&&!kid?'<button class="sx-rep" data-sxalong="'+p.id+'">'+ic('git-fork')+'Play along'+(SXP.filter(x=>x.along===p.id&&!x.removed).length?' · '+SXP.filter(x=>x.along===p.id&&!x.removed).length:'')+'</button>':'')+
   (kid||full?'':'<button class="sx-rep" data-sxopen="'+p.id+'">'+ic('message-circle')+(n?pl(n,'reply','replies'):'Reply')+'</button>')+
   '<button class="sx-save'+(SX.saved[p.id]?' on':'')+'" data-sxsave="'+p.id+'" aria-label="'+(SX.saved[p.id]?'Unsave':'Save')+'">'+ic('bookmark')+'</button></footer>')+'</article>'}
function sxThread(p){const me=sxMe(),kid=sxKid(),staff=sxStaff();
 const one=(r,path,depth)=>'<div class="sx-r'+(depth?' in':'')+(r.best?' best':'')+'">'+avS(r.by)+'<span class="sx-rb"><b>'+esc(r.by===me?'You':r.by)+(r.role==='teacher'?'<em>Teacher</em>':r.role==='office'?'<em>MAM</em>':'')+(r.best?'<em class="ok">'+ic('circle-check')+'Answer</em>':'')+'</b><p>'+(r.at?'<time>'+esc(r.at)+'</time> ':'')+esc(r.t)+(r.held?' <i>· a quick look first</i>':'')+'</p>'+
  (kid?'':'<span class="sx-ra"><button data-sxquote="'+path+'">Reply</button>'+(staff&&p.kind==='question'&&!depth?'<button data-sxbest="'+path+'">'+(r.best?'Unmark answer':'Mark as the answer')+'</button>':'')+'</span>')+
  ((r.replies||[]).filter(x=>!x.held||x.by===me||staff).map((x,j)=>one(x,path+'-'+j,1)).join(''))+'</span></div>';
 const q=SX.quote?(()=>{const [a,b]=SX.quote.split('-');const r=p.replies[+a];return r?(b!=null?r.replies[+b]:r):null})():null;
 return '<div class="sx-th"><header class="sx-thh"><button class="ap-btn sm" data-sxclose aria-label="Close the thread">'+ic('x')+'</button><b>Thread</b><small>'+esc(sxCh(p.ch).name)+'</small></header><div class="sx-thb">'+sxPost(p,true)+
  '<div class="sx-rs"><p class="sx-rn">'+(sxReplies(p)?pl(sxReplies(p),'reply','replies'):'No replies yet. Be the first to say something kind.')+'</p>'+p.replies.filter(r=>!r.held||r.by===me||staff).map((r,i)=>one(r,String(i),0)).join('')+'</div></div>'+
  (kid?'<p class="sx-kidnote">'+ic('heart')+'Send a reaction to cheer them on.</p>':'<form class="sx-rf" data-sxreply="'+p.id+'">'+(q?'<div class="sx-q"><span>Replying to <b>'+esc(q.by)+'</b></span><button type="button" data-sxquote="" aria-label="Cancel">'+ic('x')+'</button></div>':'')+'<div class="sx-rfi">'+avS(me)+'<textarea id="sxr" rows="1" placeholder="'+(q?'Reply to '+esc(q.by.split(' ')[0]):'Reply')+'"></textarea><button aria-label="Send">'+ic('arrow-up')+'</button></div>'+(p.media&&!q?'<small class="sx-hint">Start with a time like 0:24 to comment on that moment.</small>':'')+'</form>')+'</div>'}
function spaceApp2(){const role=sxRole(),staff=sxStaff(),kid=sxKid(),me=sxMe(),kind=portalOf(),mine=sxMyCh(),narrow=innerWidth<900;
 const back=role==='admin'?['#classes','Console']:kind==='teach'?['#teach/today','Your portal']:kind==='kids'?['#kids/home','Home']:['#learn/today','Your portal'];
 if(SX.ch&&!mine.some(c=>c.slug===SX.ch)){SX.ch=null;SX.view='home'}
 const views=[['all','Home','house'],['unread','Unread','inbox',mine.reduce((a,c)=>a+sxUnread(c),0)],['mentions','Mentions','at-sign'],['questions','Questions','circle-help'],['saved','Saved','bookmark',Object.keys(SX.saved).length],['mine','My posts','user']];
 const tools=[['picks','Teacher’s picks','award'],['challenge','Challenge','trophy'],['events','Events','calendar-days']].concat(staff?[['mod','Waiting','shield-check',COMM.held.length+SXP.filter(p=>p.waiting&&!p.removed).length]]:[]);
 const aside='<aside class="sx-side'+(SX.sheet?' open':'')+'" aria-label="Space"><div class="sx-brand"><span class="sx-logo">'+ic('sparkles')+'</span><span><b>MAM Space</b><small>Lagos · main centre</small></span>'+(narrow?'<button class="ap-btn sm" data-sxsheet aria-label="Close">'+ic('x')+'</button>':'')+'</div>'+
  '<button class="sx-new" data-sxnew>'+ic('plus')+'New post</button><label class="sx-search">'+ic('search')+'<input id="sxq" value="'+esc(SX.q)+'" placeholder="Search posts and people" aria-label="Search the Space"></label>'+
  '<nav class="sx-nav"><div class="sx-g">'+views.map(v=>'<button class="sx-ni'+(SX.view==='home'&&SX.filter===v[0]?' on':'')+'" data-sxview="'+v[0]+'">'+ic(v[2])+'<span>'+v[1]+'</span>'+(v[3]?'<i>'+v[3]+'</i>':'')+'</button>').join('')+'</div>'+
  '<div class="sx-g"><p class="sx-gl">Your channels<span>'+mine.length+'</span></p>'+mine.map(c=>{const u=sxUnread(c);return '<button class="sx-ni ch'+(SX.view==='channel'&&SX.ch===c.slug?' on':'')+(u?' un':'')+'" data-sxch="'+c.slug+'">'+sxTile(c,24)+'<span>'+esc(c.name)+'</span>'+(u?'<i>'+u+'</i>':'')+'</button>'}).join('')+(role==='student'?'<p class="sx-gn">Your channels follow your classes.</p>':'')+'</div>'+
  '<div class="sx-g"><p class="sx-gl">Tools</p>'+tools.map(v=>'<button class="sx-ni'+(SX.view===v[0]?' on':'')+'" data-sxtool="'+v[0]+'">'+ic(v[2])+'<span>'+v[1]+'</span>'+(v[3]?'<i class="w">'+v[3]+'</i>':'')+'</button>').join('')+'</div></nav>'+
  '<div class="sx-me">'+avS(me)+'<span><b>'+esc(me)+'</b><small>'+(staff?role==='admin'?'Office':'Teacher':'Student')+'</small></span></div><a class="sx-out" href="'+back[0]+'">'+ic('arrow-left')+back[1]+'</a></aside>';
 /* main */
 const c=SX.view==='channel'?sxCh(SX.ch):null;
 const vLab={all:['Home','Everything from your channels'],unread:['Unread','New since yesterday'],mentions:['Mentions','Where someone named you'],questions:['Questions','Questions from your channels. Answered ones show the answer.'],saved:['Saved','Posts you kept for later'],mine:['My posts','Everything you’ve shared']}[SX.filter];
 let head,body;
 if(SX.view==='mod'&&staff){head='<span class="sx-htile">'+ic('shield-check')+'</span><span><h1>Waiting</h1><p>Held until you decide. The author sees it as “a quick look first”.</p></span>';
  const held=COMM.held.map(h=>({id:h.id,by:h.by,kind:h.kind,text:h.text,why:h.why})).concat(SXP.filter(p=>p.waiting&&!p.removed).map(p=>({id:'p:'+p.id,by:p.by,kind:sxCh(p.ch).name,text:p.text,why:p.held||'Video'})));
  body=held.map(h=>'<div class="sx-mod">'+avS(h.by)+'<span><b>'+esc(h.by)+'</b><small>'+esc(h.kind)+' · '+esc(h.why)+'</small><blockquote>'+esc(h.text||'(recording)')+'</blockquote></span><span class="sx-moda"><button class="spill s" data-sxheld="'+h.id+'|down">Take down</button><button class="spill" data-sxheld="'+h.id+'|ok">Let it through</button></span></div>').join('')||'<div class="u-empty"><p>Nothing waiting. All clear.</p></div>'}
 else if(SX.view==='challenge'){const ch=COMM.challenge;head='<span class="sx-htile">'+ic('trophy')+'</span><span><h1>Challenge of the week</h1><p>One small thing to try. Ends '+D.fd(ch.ends)+'.</p></span>';
  body='<section class="cm-chal"><small>'+ic('trophy')+'This week</small><b>'+esc(ch.title)+'</b><p>'+esc(ch.text)+'</p><div><button class="spill" data-sxnew="work">'+(COMM.joined?'Post another':'Join in')+'</button><span>'+pl(ch.joined+(COMM.joined?1:0),'person','people')+' have joined</span></div></section>'+
   '<h2 class="sx-h2">Entries</h2><div class="sx-feed">'+SXP.filter(p=>/slow|scale/i.test(p.text)&&!p.removed).map(p=>sxPost(p)).join('')+'</div>'}
 else if(SX.view==='picks'){head='<span class="sx-htile">'+ic('award')+'</span><span><h1>Teacher’s picks</h1><p>Each Friday the teachers pick playing worth hearing, and say why.</p></span>';body='<div class="sx-feed">'+(SXP.filter(p=>p.pick&&!p.removed&&sxMyCh().some(c=>c.slug===p.ch)).map(p=>sxPost(p)).join('')||'<div class="u-empty"><p>No picks yet this week.</p></div>')+'</div>'}
 else if(SX.view==='events'){head='<span class="sx-htile">'+ic('calendar-days')+'</span><span><h1>Events</h1><p>What’s coming up at the academy.</p></span>';
  body=RECITALS.filter(r=>r.date>NOW).sort((a,b)=>a.date-b.date).map(r=>'<div class="sx-ev"><span class="rc-mini"><small>'+r.date.toLocaleDateString('en-GB',{month:'short'})+'</small><b>'+r.date.getDate()+'</b></span><span><b>'+esc(r.name)+'</b><small>'+hh(r.time)+' · '+esc(r.venue)+(r.pieces?' · '+esc(r.pieces):r.entries?' · '+esc(r.entries):'')+'</small></span><a class="spill s" href="#'+(kind==='kids'?'kids/show':kind==='teach'?'teach/recitals':kind==='learn'?'learn/recitals':'recitals')+'">Details</a></div>').join('')}
 else{head=c?sxTile(c,44)+'<span><h1>'+esc(c.name)+'</h1><p>'+esc(c.desc)+'</p></span>':'<span class="sx-htile">'+ic(SX.filter==='all'?'house':views.find(v=>v[0]===SX.filter)[2])+'</span><span><h1>'+vLab[0]+'</h1><p>'+vLab[1]+'</p></span>';
  const L=sxVisible(),canPost=!c||!c.staff||staff;
  const slides=[['trophy','Challenge of the week',COMM.challenge.title,COMM.challenge.text,'Join in','tool:challenge'],['calendar-days','Saturday 12 December','December showcase','15:00 in the Hall. Performers by 14:15.','See the programme','tool:events'],['hand','New here?','Say hello in Start here','Tell us your name and what you play.','Go to Start here','ch:start']];
  const s=slides[SX.car%slides.length];
  body=(SX.view==='home'&&SX.filter==='all'&&!SX.q?'<section class="sx-car"><span class="sx-car-ic">'+ic(s[0])+'</span><span class="sx-car-b"><small>'+esc(s[1])+'</small><b>'+esc(s[2])+'</b><p>'+esc(s[3])+'</p></span><button class="spill" data-sxgo="'+s[5]+'">'+esc(s[4])+'</button><span class="sx-dots">'+slides.map((x,i)=>'<button class="'+(i===SX.car%slides.length?'on':'')+'" data-sxcar="'+i+'" aria-label="Slide '+(i+1)+'"></button>').join('')+'</span></section>':'')+
   (canPost?'<div class="sx-prompt">'+avS(me)+'<button class="sx-pin" data-sxnew>'+(kid?'What did you play today?':c?'Post in '+esc(c.name):'Share your playing or ask a question')+'</button><span class="sx-qt"><button data-sxnew="question">'+ic('circle-help')+'Ask</button><button data-sxnew="work">'+ic('music')+'Show my playing</button>'+(kid?'':'<button data-sxnew="poll">'+ic('chart-bar')+'Poll</button>')+'</span></div>':'<p class="sx-ro">'+ic('lock')+'Only staff post in '+esc(c.name)+'. You can react and reply.</p>')+
   '<div class="sx-feed">'+(L.map(p=>sxPost(p)).join('')||'<div class="u-empty"><p>'+(SX.q?'Nothing matches “'+esc(SX.q)+'”.':SX.filter==='saved'?'Nothing saved yet. Tap the bookmark on a post to keep it.':'Nothing here yet.')+'</p></div>')+'</div>'}
 const open=SX.open&&SXP.find(p=>p.id===SX.open&&!p.removed);
 const pane=open?'<section class="sx-pane">'+sxThread(open)+'</section>':'<section class="sx-pane idle"><div class="spa-card"><h3>Coming up</h3><div class="spa-next"><span class="spa-date"><small>Sat</small><b>12</b></span><span><b>December showcase</b><small>15:00 · the Hall</small></span></div></div>'+
  '<div class="spa-card"><h3>How the Space works</h3>'+(staff?SPX_RULES:SPX_RULES_KID).slice(0,4).map(r=>'<p class="sx-rule">'+ic(r[0])+'<span>'+esc(r[1].replace('Your marks are just for you and your family.','Reactions aren’t a score. Only you see how many you got.'))+'</span></p>').join('')+'</div></section>';
 $('#app').innerHTML='<div class="cl sx'+(open?' th':'')+'">'+aside+(SX.sheet?'<div class="sx-scrim" data-sxsheet></div>':'')+
  '<main class="sx-main'+(open&&narrow?' hide':'')+'"><header class="sx-head">'+(narrow?'<button class="ap-btn" data-sxsheet aria-label="Menu">'+ic('menu')+'</button>':'')+head+'</header><div class="sx-body">'+body+'</div></main>'+pane+
  '<div class="toast" id="toast" role="status">'+ic('circle-check')+'<span id="tmsg"></span><button id="tundo" hidden>Undo</button></div></div>';
 document.title=(c?c.name+' · ':'')+'MAM Space';if(window.lucide)lucide.createIcons({attrs:{class:'ac-ico'}})}
spaceApp=spaceApp2;
function sxCompose(kind,ch,along){const staff=sxStaff(),kid=sxKid(),opts=sxMyCh().filter(c=>!c.staff||staff),cur=ch||SX.ch||(opts.find(c=>c.inst)||opts[0]).slug;
 Modal.open({title:along?'Play along with '+along.by.split(' ')[0]:kind==='question'?'Ask a question':kind==='poll'?'Start a poll':kind==='work'?'Show my playing':'New post',sub:along?'Record yourself over their recording. They’re told, and both posts link to each other.':kid?'A teacher has a quick look first.':'Be kind and specific.',
  fields:[{id:'ch',l:'Channel',type:'select',req:1,v:cur,opts:opts.map(c=>[c.slug,c.name]),half:1},{id:'k',l:'Kind',type:'select',req:1,half:1,v:kind||'work',opts:[['work','Show my playing'],['question','Ask a question']].concat(kid?[]:[['poll','Poll']]).concat(staff?[['announce','Announcement']]:[])},
   {id:'t',l:'What do you want to say?',type:'textarea',req:1,v:kind==='work'&&SX.view==='challenge'?'My slowest scale':''},{id:'a',l:'Ask for feedback on something',ph:'e.g. Is my tempo steady?'},{id:'m',l:'Add',type:'select',v:kind==='work'?'audio':'none',half:1,opts:[['none','Nothing'],['audio','A recording'],['video','A video'],['photo','A photo']]},{id:'o',l:'Poll answers, one per line',type:'textarea',ph:'Only for a poll',half:1}],submit:'Post',
  onSave:v=>{const why=!staff&&spxScreen(v.t),p={id:'x'+Date.now(),ch:v.ch,kind:v.k,by:sxMe(),role:staff?(sxRole()==='teacher'?'teacher':'office'):null,kid,at:new Date(NOW),text:v.t,ask:v.a||null,along:along?along.id:null,media:v.m!=='none'?{kind:v.m,dur:'0:42'}:null,reacts:{},replies:[]};
   if(v.k==='poll')p.poll=(v.o||'Yes\nNo').split('\n').map(x=>x.trim()).filter(Boolean).map(x=>[x,0]);
   if(why||(v.m==='video'&&!staff)){p.waiting=true;p.held=why||'Video'}
   if(SX.view==='challenge')COMM.joined=true;
   SXP.unshift(p);SX.view='channel';SX.ch=v.ch;SX.open=null;keepScroll(render);toast(p.waiting?'Posted. A teacher has a quick look first, then everyone sees it.':'Posted in '+sxCh(v.ch).name,()=>{p.removed=true;keepScroll(render)})}})}
document.addEventListener('click',e=>{if(!document.querySelector('.cl.sx'))return;const t=e.target.closest('[data-sxview],[data-sxch],[data-sxtool],[data-sxnew],[data-sxopen],[data-sxclose],[data-sxreact],[data-sxsave],[data-sxvote],[data-sxquote],[data-sxbest],[data-sxmenu],[data-sxheld],[data-sxsheet],[data-sxcar],[data-sxgo],[data-sxalong]');if(!t)return;
 if(t.matches('article[data-sxopen]')&&e.target.closest('button,a,input,textarea,.sq-att,.sx-poll'))return;
 e.preventDefault();e.stopImmediatePropagation();const d=t.dataset,P=id=>SXP.find(p=>p.id===id),narrow=innerWidth<900;
 if(d.sxview){SX.view='home';SX.filter=d.sxview;SX.ch=null;SX.sheet=false;SX.open=null;window.scrollTo(0,0);return render()}
 if(d.sxch){SX.view='channel';SX.ch=d.sxch;SX.read[d.sxch]=1;SX.sheet=false;SX.open=null;window.scrollTo(0,0);return render()}
 if(d.sxtool){SX.view=d.sxtool;SX.sheet=false;SX.open=null;return render()}
 if(d.sxgo){const [a,b]=d.sxgo.split(':');if(a==='tool')SX.view=b;else{SX.view='channel';SX.ch=b}return render()}
 if(d.sxcar){SX.car=+d.sxcar;return keepScroll(render)}
 if(t.hasAttribute('data-sxsheet')){SX.sheet=!SX.sheet;return keepScroll(render)}
 if(t.hasAttribute('data-sxnew'))return sxCompose(d.sxnew||'');
 if(d.sxalong){const o=SXP.find(p=>p.id===d.sxalong);return sxCompose('work',o.ch,o)}
 if(d.sxopen){SX.open=d.sxopen;SX.quote=null;keepScroll(render);if(!sxKid())setTimeout(()=>{const x=document.getElementById('sxr');if(x&&!narrow)x.focus()},40);return}
 if(t.hasAttribute('data-sxclose')){SX.open=null;return keepScroll(render)}
 if(d.sxreact){const [id,em]=d.sxreact.split('|');SX.react[id]=SX.react[id]===em?null:em;return keepScroll(render)}
 if(d.sxsave){if(SX.saved[d.sxsave])delete SX.saved[d.sxsave];else SX.saved[d.sxsave]=1;keepScroll(render);return toast(SX.saved[d.sxsave]?'Saved · find it under Saved':'Removed from Saved')}
 if(d.sxvote){const [id,i]=d.sxvote.split('|'),p=P(id);if(p.voted!=null)return;p.poll[+i][1]++;p.voted=+i;return keepScroll(render)}
 if(d.sxquote!=null){SX.quote=d.sxquote||null;keepScroll(render);return setTimeout(()=>{const x=document.getElementById('sxr');if(x)x.focus()},30)}
 if(d.sxbest){const p=P(SX.open),r=p.replies[+d.sxbest.split('-')[0]];const was=r.best;p.replies.forEach(x=>x.best=false);r.best=!was;keepScroll(render);return toast(r.best?'Marked as the answer · it shows under the question':'Unmarked')}
 if(d.sxheld){const [id,act]=d.sxheld.split('|');if(id.startsWith('p:')){const p=P(id.slice(2));if(act==='ok'){p.waiting=false;p.held=null}else p.removed=true}else COMM.held=COMM.held.filter(h=>h.id!==id);keepScroll(render);return toast(act==='ok'?'Let through · everyone sees it now':'Taken down · they’re told why, kindly')}
 if(d.sxmenu){const p=P(d.sxmenu),staff=sxStaff(),mine=p.by===sxMe();return Dd.open(t,{items:[{id:'copy',label:'Copy link',icon:'link'},{id:'save',label:SX.saved[p.id]?'Unsave':'Save',icon:'bookmark'}].concat(staff?[{id:'pin',label:p.pinned?'Unpin':'Pin to the top',icon:'pin'},p.media?{id:'pick',label:p.pick?'Remove from picks':'Teacher’s pick',icon:'award'}:null,{id:'down',label:'Take down',icon:'x',danger:true}]:mine?[{id:'del',label:'Delete',icon:'trash-2',danger:true}]:[{id:'rep',label:'Tell a teacher',icon:'flag'}]).filter(Boolean),
  onPick:id=>{if(id==='copy')toast('Link copied');if(id==='save'){if(SX.saved[p.id])delete SX.saved[p.id];else SX.saved[p.id]=1}if(id==='pin')p.pinned=!p.pinned;if(id==='pick'){p.pick=p.pick?null:sxMe();toast(p.pick?'Picked · '+p.by.split(' ')[0]+' is told':'Removed from picks')}if(id==='down'||id==='del'){p.removed=true;if(SX.open===p.id)SX.open=null;toast(id==='del'?'Deleted':'Taken down')}if(id==='rep')toast('Thanks for telling us · a teacher will look, and nobody sees who told');keepScroll(render)}})}},true);
document.addEventListener('submit',e=>{const f=e.target;if(!f.matches||!f.matches('[data-sxreply]'))return;e.preventDefault();e.stopImmediatePropagation();const p=SXP.find(x=>x.id===f.dataset.sxreply),ta=f.querySelector('textarea'),v=ta.value.trim();if(!v)return;
 const me=sxMe(),why=!sxStaff()&&spxScreen(v),tm=v.match(/^(\d{1,2}:\d{2})\s+([\s\S]*)$/),r={by:me,t:tm?tm[2]:v,at:tm?tm[1]:null,held:!!why,role:sxRole()==='teacher'?'teacher':null};
 if(SX.quote){const [a]=SX.quote.split('-');(p.replies[+a].replies=p.replies[+a].replies||[]).push(r)}else p.replies.push(r);
 if(why)COMM.held.unshift({id:'hr'+Date.now(),by:me,kind:'Reply',at:new Date(NOW),text:v,why});SX.quote=null;keepScroll(render);
 const b=document.querySelector('.sx-thb');if(b)b.scrollTop=b.scrollHeight;if(why)toast('Sent. A teacher has a quick look first.')},true);
document.addEventListener('keydown',e=>{if(e.target.id==='sxr'&&e.key==='Enter'&&!e.shiftKey&&!e.isComposing){e.preventDefault();e.target.form.requestSubmit()}if(e.key==='Escape'&&document.querySelector('.cl.sx')&&SX.open&&!document.querySelector('.md-wrap,.dd')){SX.open=null;keepScroll(render)}});
document.addEventListener('input',e=>{if(e.target.id==='sxr'){e.target.style.height='auto';e.target.style.height=Math.min(e.target.scrollHeight,160)+'px'}if(e.target.id!=='sxq')return;SX.q=e.target.value;if(SX.view!=='home'&&SX.view!=='channel'){SX.view='home';SX.filter='all'}const pos=e.target.selectionStart;render();const i=document.getElementById('sxq');if(i){i.focus();i.setSelectionRange(pos,pos)}});
window.addEventListener('resize',()=>{if(document.querySelector('.cl.sx'))render()});
