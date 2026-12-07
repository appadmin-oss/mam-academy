/* ── Class and Space, one standalone app.
   Class = Google Classroom, but better: Stream (announcements and questions), Classwork (work grouped by week, hand-ins
   private to the teacher), People, Marks. Space = the academy's community: everyone shares their playing, cheers each
   other on, a weekly challenge, channels by instrument. Quietly moderated; children see no public counts (ICO code,
   standards 11 and 13). Families keep the class inside their own portal. ── */
const CHEERS=['Lovely','Great pulse','Keep going','So clean'];
const COMM={ch:'all',posts:[
 {id:'c2',by:'Mrs Adaeze Nnaji',role:'teacher',inst:'Piano',at:D.d(-1),pinned:true,text:'Challenge of the week: play any scale as slowly as you can, and keep it even. Post yours here.',media:{kind:'audio',dur:'0:40'},cheers:{Lovely:9,'Keep going':4},comments:[]},
 {id:'c1',by:'Aisha Bello',inst:'Guitar',at:D.d(0),text:'First time playing Romanza all the way through!',media:{kind:'audio',dur:'1:05'},cheers:{Lovely:6,'Great pulse':2},comments:[{by:'Mr Femi Ojo',t:'Brilliant. That ending is lovely.'}]},
 {id:'c4',by:'Femi Bakare',inst:'Drums',kid:true,at:D.d(0),text:'My first fill!',media:{kind:'audio',dur:'0:18'},cheers:{'Keep going':5,Lovely:3},comments:[]},
 {id:'c3',by:'Kemi Adebayo',inst:'Voice',at:D.d(-1),text:'Practising “O Holy Night” for the showcase.',media:{kind:'audio',dur:'1:31'},cheers:{Lovely:7},comments:[]},
 {id:'c6',by:'Obi Nwachukwu',inst:'Piano',at:D.d(-2),text:'Does anyone else find hands together really hard at first?',cheers:{},comments:[{by:'Mrs Adaeze Nnaji',t:'Everyone does. Slow it right down, one bar at a time.'},{by:'Mariam Sani',t:'Yes! It gets easier, promise.'}]},
 {id:'c5',by:'MAM Academy',role:'office',at:D.d(-3),text:'December showcase: Saturday 12 December, 15:00, in the Hall. Families welcome.',cheers:{Lovely:12},comments:[]}],
 held:[{id:'ch1',by:'Kunle Ojo',kind:'Comment',at:D.d(0),text:'follow me on tiktok',why:'Moving off MAM'}],
 challenge:{title:'Slowest scale',text:'Play any scale as slowly as you can, and keep it even.',ends:D.d(5),joined:7},
 mine:{},open:{},draft:''};
const COMM_CH=[['all','Everyone'],['Piano','Piano'],['Guitar','Guitar'],['Voice','Voice'],['Drums','Drums'],['q','Questions']];
const isKid=()=>portalOf()==='kids';
const cmMe=()=>{const r=spxRole();return r==='student'?(isKid()?KID.name:ME_S.name):r==='teacher'?ME_T.name:'MAM office'};

/* the rail: Space first, then classes */
function spaRail(active){const role=spxRole(),kind=portalOf(),mod=spxMod(),me=cmMe();
 const back=role==='admin'?['#classes','Console']:kind==='teach'?['#teach/today','Today']:kind==='kids'?['#kids/home','Home']:['#learn/today','Today'];
 const mine=role==='admin'?D.classes.slice(0,6):kind==='teach'?T_CLS:kind==='kids'?[KCLS()]:ME_S.classes.map(clsById).filter(Boolean);
 const pre=role==='admin'?'#':kind==='teach'?'#teach/':kind==='kids'?'#kids/':'#learn/';
 const href=c=>role==='admin'?'#classroom/'+c.id:kind==='kids'?'#kids/classroom':pre+'classroom-'+c.id;
 return '<nav class="spa-rail" aria-label="Classes and Space"><a class="spa-back" href="'+back[0]+'">'+ic('chevron-left')+'<span>'+back[1]+'</span></a>'+
  '<a class="spa-ri sp1'+(active==='space'?' on':'')+'" href="'+pre+'space">'+ic('sparkles')+'<span>Space</span>'+(mod&&COMM.held.length?'<i>'+COMM.held.length+'</i>':'')+'</a>'+
  '<p class="spa-lbl">Classes</p>'+mine.map(c=>'<a class="spa-ri'+(c.id===active?' on':'')+'" href="'+href(c)+'"'+(c.id===active?' aria-current="page"':'')+'>'+ic(SPX_IC[courseOf(c)]||'music')+'<span>'+esc(c.name)+'</span>'+(mod&&spx(c).held.length?'<i>'+spx(c).held.length+'</i>':'')+'</a>').join('')+
  '<span class="sp"></span><div class="spa-me">'+avS(me)+'<span><b>'+esc(me)+'</b><small>'+(mod?role==='admin'?'Office':'Teacher':'Student')+'</small></span></div></nav>'}
const spaShell=(active,back,main,aside,extra)=>{const me=cmMe();$('#app').innerHTML='<div class="cl spa nr"><header class="spa-top"><a class="spa-back" href="'+back[0]+'">'+ic('chevron-left')+'<span>'+back[1]+'</span></a><span></span><span class="spa-top-r">'+avS(me)+'</span></header><main class="spa-main"><div class="spa-col">'+main+'</div>'+aside+'</main>'+(extra||'')+'<div class="toast" id="toast" role="status">'+ic('circle-check')+'<span id="tmsg"></span><button id="tundo" hidden>Undo</button></div></div>';if(window.lucide)lucide.createIcons({attrs:{class:'ac-ico'}})};

/* one post shape for the Stream and the Space: a quiet card, a compact attachment, comments underneath */
function spMediaRow(p,label){if(!p.media)return '';const on=SPXS.playing===p.id,m=p.media;
 if(m.kind==='photo')return '<div class="sq-att"><span class="sq-ph">'+ic('image')+'</span><span><b>Photo</b><small>Tap to open</small></span></div>';
 return '<div class="sq-att'+(on?' on':'')+'"><button class="sq-play" data-spplay="'+p.id+'" aria-label="'+(on?'Pause':'Play')+'">'+ic(on?'pause':'play')+'</button><span><b>'+esc(label||(m.kind==='video'?'Video':'Recording'))+'</b><small>'+(on?'Playing · ':'')+m.dur+'</small></span><span class="sq-bar"><i'+(on?' class="on"':'')+'></i></span></div>'}
function sqComments(list,me,openAll,allAttr,id,form,kid){const n=list.length,show=openAll||n<=2?list:list.slice(-2),T=SPXS.thread||'';
 const one=(c,i,depth)=>{const key=id+'.'+i,rs=(c.replies||[]).filter(r=>!r.held||r.by===me||spxMod());
  return '<div class="sq-c'+(depth?' rp':'')+'">'+avS(c.by)+'<span class="sq-cb"><b>'+esc(c.by===me?'You':c.by)+(c.at?' <time>'+esc(c.at)+'</time>':'')+'</b><p>'+esc(c.t)+(c.held?' <em>· a quick look first</em>':'')+'</p>'+
   (depth||kid?'':'<button class="sq-rb" data-sqreply="'+key+'">Reply'+(rs.length?' · '+rs.length:'')+'</button>')+
   (rs.length?'<div class="sq-rs">'+rs.map((r,j)=>one(r,i+'-'+j,1)).join('')+'</div>':'')+
   (T===key?'<form class="sq-in sm" data-sqthread="'+key+'">'+avS(me)+'<input placeholder="Reply to '+esc(c.by===me?'yourself':c.by.split(' ')[0])+'" aria-label="Reply"><button aria-label="Send">'+ic('send-horizontal')+'</button></form>':'')+'</span></div>'};
 const idx=c=>list.indexOf(c);
 return '<footer class="sq-f">'+(n>2?'<button class="sq-n" '+allAttr+'="'+id+'">'+ic('messages-square')+(openAll?'Show fewer':'View all '+n+' comments')+'</button>':n?'<span class="sq-n">'+ic('messages-square')+pl(n,'comment')+'</span>':'')+
  (show.length?'<div class="sq-cms">'+show.map(c=>one(c,idx(c),0)).join('')+'</div>':'')+(form||'')+'</footer>'}
function streamPost(k,S,p){const role=spxRole(),me=spxMe(k),mod=spxMod(),vc=p.comments.filter(c=>!c.held||mod||c.by===me);
 return '<article class="sq'+(p.pinned?' pin':'')+'"><header class="sq-h">'+avS(p.by)+'<span><b>'+esc(p.by===me?'You':p.by)+'</b><small>'+D.fd(p.at)+(p.role==='teacher'&&p.by!==me?' · Teacher':p.role==='office'?' · Office':'')+'</small></span>'+(p.pinned?'<span class="sq-pin" title="Pinned">'+ic('pin')+'</span>':'')+(role!=='family'?'<button class="ap-btn sm" data-spmenu="'+p.id+'" aria-label="More">'+ic('ellipsis')+'</button>':'')+'</header>'+
  (p.text?'<p class="sq-t">'+esc(p.text)+'</p>':'')+spMediaRow(p,p.role==='teacher'?'The track · '+S.week.title:null)+(p.waiting?'<p class="sq-wait">'+ic('clock')+(mod?'Waiting for you':'A quick look first, then the class sees it')+'</p>':'')+
  (p.waiting?'':sqComments(vc,me,S.open['s:'+p.id],'data-spall','s:'+p.id,role!=='family'?'<form class="sq-in" data-spreplyf="'+p.id+'">'+avS(me)+'<input placeholder="Add a class comment" aria-label="Add a class comment"><button aria-label="Send">'+ic('send-horizontal')+'</button></form>':''))+'</article>'}

/* ── Class: Stream · Classwork · People · Marks ── */
const markOf=(S,task,name)=>{const p=S.posts.find(x=>x.task===task.id&&x.by===name&&!x.removed);if(p)return p;if(task.id==='t1')return null;
 const h=[...name].reduce((a,c)=>a+c.charCodeAt(0),0)+task.id.length;if(task.id==='t0'&&h%7===0)return null;const b=['Secure','Working','Strong','Secure'];return {mark:{a:b[h%4],b:b[(h+1)%4],remark:''},auto:true}};
function cwItem(k,S,x,role,mod,me){const open=SPXS.cw===x.id,cur=x===S.task,p=S.posts.find(q=>q.task===x.id&&q.by===me&&!q.removed),ro=rosterOf(k);
 const st=role==='student'?(p?(p.mark?['ok','Marked']:['ok','Handed in']):(x.due<NOW?['bad','Missing']:['', 'Due '+D.fd(x.due)])):null;
 const done=cur?spxDone(S,x):x.done;
 let det='';
 if(open){det='<div class="cw-d"><p>'+esc(S.week.objectives[x.obj])+'. Record it, listen back once, then hand it in. Marked on '+esc(x.crit.toLowerCase())+'.</p>'+
  '<div class="cw-att"><span>'+ic('file-text')+'Practice sheet · week '+(x.week||S.week.n)+'.pdf</span><span>'+ic('audio-lines')+'The track · '+esc(S.week.title)+'</span></div>';
  if(role==='student')det+='<div class="cw-mine"><div class="cw-mine-h"><b>Your work</b><span class="cw-st '+st[0]+'">'+st[1]+'</span></div>'+
   (p?spxMedia(p)+(p.mark?'<div class="spmark">'+ic('lock')+'<span><b>'+esc(p.mark.a)+' · '+esc(p.mark.b)+'</b><small>'+esc(x.crit)+'</small><small class="r">'+esc(p.mark.remark)+'</small></span></div>':'<p class="spmut">Only '+esc(k.teacher)+' and your family see this.</p>'):
    '<p class="spmut">Only '+esc(k.teacher)+' and your family see your work.</p><button class="spill" data-cwhand="'+x.id+'">'+ic('upload')+'Add your recording</button>')+
   '<form class="cw-pc" data-cwpc="'+x.id+'"><input placeholder="Private note to '+esc(lastName(k.teacher))+'" aria-label="Private note"><button aria-label="Send">'+ic('arrow-up')+'</button></form></div>';
  if(mod){det+='<div class="cw-sw"><div class="cw-mine-h"><b>Student work</b><span class="spmut">'+done+' of '+x.of+' handed in</span></div>'+ro.map(r=>{const m=cur?S.posts.find(q=>q.task===x.id&&q.by===r.name&&!q.removed):markOf(S,x,r.name);
    return '<div class="cw-r">'+avS(r.name)+'<span><b>'+esc(r.name)+'</b><small>'+(!m?(x.due<NOW?'Missing':'Not handed in'):m.mark?esc(m.mark.a+' · '+m.mark.b):m.waiting?'Waiting for your look':'To mark')+'</small></span>'+(m&&!m.mark&&!m.auto?'<button class="spill s" data-spmark="'+m.id+'">Mark</button>':m&&m.mark?ic('circle-check'):'')+'</div>'}).join('')+'</div>'}
  det+='</div>'}
 return '<div class="cw-i'+(open?' open':'')+'"><button class="cw-h" data-cwopen="'+x.id+'" aria-expanded="'+open+'"><span class="cw-ic">'+ic('clipboard-list')+'</span><span><b>'+esc(x.title)+'</b><small>'+(role==='student'?esc(st[1]):'Due '+D.fd(x.due)+' · '+done+' of '+x.of+' handed in')+'</small></span>'+(role==='student'&&st[0]?'<span class="cw-st '+st[0]+'">'+(st[0]==='ok'?ic('check'):'')+'</span>':'')+ic(open?'chevron-up':'chevron-down')+'</button>'+det+'</div>'}
function classMain(k){const S=spx(k),role=spxRole(),mod=spxMod(),me=spxMe(k),online=k.mode&&k.mode!=='onsite',d=SPXS.draft,ro=rosterOf(k);
 if(!['stream','work','people','marks','waiting'].includes(SPXS.tab))SPXS.tab='stream';
 const tabs=[['stream','Stream'],['work','Classwork'],['people','People'],['marks',mod?'Marks':'My marks']].concat(mod&&S.held.length?[['waiting','Waiting · '+S.held.length]]:[]);
 let body='';
 if(SPXS.tab==='stream'){const vis=S.posts.filter(p=>!p.removed&&!p.task&&(mod||!p.waiting||p.by===me)),ord=vis.filter(p=>p.pinned).concat(vis.filter(p=>!p.pinned).sort((a,b)=>b.at-a.at)),att=SPXS.att||d.files.length;
  const due=S.task,myHand=S.posts.find(p=>p.task===due.id&&p.by===me&&!p.removed);
  body='<div class="spwk-s">'+spxWeek(k,S,role,mod)+'</div>'+
   '<form class="spdock'+(att?' open':'')+'" data-spcomp><div class="spdock-r"><span class="spdock-me">'+avS(me)+'</span><button type="button" class="spdock-p" data-spplus aria-label="Add a file">'+ic(SPXS.att?'x':'plus')+'</button><textarea id="spq" rows="1" placeholder="'+(mod?'Announce something to your class':'Ask your class a question')+'">'+esc(d.text)+'</textarea><button class="spdock-s" aria-label="Post">'+ic('arrow-up')+'</button></div>'+
   '<div class="spdock-x">'+d.files.map((f,i)=>'<span class="spfile">'+ic(f==='video'?'video':f==='audio'?'mic':'image')+(f==='audio'?'Recording':f==='video'?'Video':'Photo')+'<button type="button" data-sprm="'+i+'" aria-label="Remove">'+ic('x')+'</button></span>').join('')+'<button type="button" data-spatt="audio">'+ic('mic')+'Audio</button><button type="button" data-spatt="photo">'+ic('image')+'Photo</button><span class="sp"></span><button class="spill spdock-post">Post</button></div></form>'+
   '<div class="sq-list">'+(ord.map(p=>streamPost(k,S,p)).join('')||'<div class="u-empty"><p>Nothing here yet.</p></div>')+'</div>'}
 if(SPXS.tab==='work'){const all=[S.task].concat(S.tasks),weeks=[...new Set(all.map(x=>x.week||S.week.n))].sort((a,b)=>b-a);
  body=(mod?'<div class="cw-top"><button class="spill" data-cwnew>'+ic('plus')+'Create</button><span class="spmut">Hand-ins are private between each student and you.</span></div>':'<p class="cw-note">'+ic('lock')+'Your work is private. Only '+esc(k.teacher)+' and your family see it.</p>')+
   '<div class="cw-tools">'+[['music-4','Score'],['users','Ensemble'],['mic','Record'],['folder-open','Library']].map(x=>'<button data-sptool="'+x[1]+'">'+ic(x[0])+'<span>'+x[1]+'</span></button>').join('')+'</div>'+
   weeks.map(w=>'<section class="cw-wk"><h2>Week '+w+'<small>'+(w===S.week.n?esc(S.week.title):w===CL_WEEK-4?'Mid-term review':esc(planOf(k)[w-1]||''))+'</small></h2>'+
    (w===S.week.n?'<div class="cw-i"><button class="cw-h" data-cwpoll><span class="cw-ic q">'+ic('list-checks')+'</span><span><b>'+esc(S.poll.q)+'</b><small>Quick check'+(S.voted!==null?' · answered':'')+'</small></span>'+ic(SPXS.cw==='poll'?'chevron-up':'chevron-down')+'</button>'+(SPXS.cw==='poll'?'<div class="cw-d">'+S.poll.opts.map((o,i)=>{const tot=S.poll.opts.reduce((a,b)=>a+b[1],0),pc=Math.round(o[1]/Math.max(1,tot)*100),show=S.voted!==null||mod;return '<button class="spo'+(S.voted===i?' on':'')+'" data-spvote="'+i+'"'+(mod||S.voted!==null?' disabled':'')+'><span>'+esc(o[0])+'</span>'+(show?'<b>'+pc+'%</b><i style="width:'+pc+'%"></i>':'')+'</button>'}).join('')+'<p class="spmut">'+(mod?'Only you see who chose what.':'Everyone sees the totals, never names.')+'</p></div>':'')+'</div>':'')+
    all.filter(x=>(x.week||S.week.n)===w).map(x=>cwItem(k,S,x,role,mod,me)).join('')+'</section>').join('')}
 if(SPXS.tab==='people')body='<section class="pp-s"><h2>Teacher</h2><div class="pp-r">'+avS(k.teacher)+'<b>'+esc(k.teacher)+'</b>'+(mod?'':'<span class="spmut">Ask in the Stream, or in class</span>')+'</div></section><section class="pp-s"><h2>Students<small>'+ro.length+'</small></h2>'+ro.map(r=>'<div class="pp-r">'+avS(r.name)+'<b>'+esc(r.name)+(r.name===me?' <em>You</em>':'')+'</b>'+(mod?'<a class="lk sm" href="'+(role==='admin'?'#students/'+r.id:'#teach/students')+'">Record</a>':'')+'</div>').join('')+'</section>';
 if(SPXS.tab==='marks'){const all=[S.task].concat(S.tasks);
  body=mod?'<p class="cw-note">'+ic('lock')+'Bands, never percentages. Each student and their family see only their own.</p><div class="mk-wrap"><table class="mk"><thead><tr><th>Student</th>'+all.map(x=>'<th><span>'+esc(x.title)+'</span><small>Due '+D.fd(x.due)+'</small></th>').join('')+'</tr></thead><tbody>'+ro.map(r=>'<tr><td>'+avS(r.name)+esc(r.name)+'</td>'+all.map(x=>{const m=x===S.task?S.posts.find(q=>q.task===x.id&&q.by===r.name&&!q.removed):markOf(S,x,r.name);return '<td>'+(!m?'<span class="mk-b none">'+(x.due<NOW?'Missing':'—')+'</span>':m.mark?'<span class="mk-b b'+SPX_BANDS.indexOf(m.mark.a)+'">'+esc(m.mark.a)+'</span>':'<button class="mk-b to" data-spmark="'+m.id+'">To mark</button>')+'</td>'}).join('')+'</tr>').join('')+'</tbody></table></div>':
  '<p class="cw-note">'+ic('lock')+'Just for you and your family.</p>'+all.map(x=>{const p=S.posts.find(q=>q.task===x.id&&q.by===me&&!q.removed);return '<div class="mk-row"><span><b>'+esc(x.title)+'</b><small>Week '+(x.week||S.week.n)+' · '+esc(x.crit)+'</small>'+(p&&p.mark&&p.mark.remark?'<em>“'+esc(p.mark.remark)+'”</em>':'')+'</span>'+(p&&p.mark?'<span class="mk-b b'+SPX_BANDS.indexOf(p.mark.a)+'">'+esc(p.mark.a)+'</span><span class="mk-b b'+SPX_BANDS.indexOf(p.mark.b)+'">'+esc(p.mark.b)+'</span>':'<span class="mk-b none">'+(p?'Waiting':x.due<NOW?'Missing':'Not yet')+'</span>')+'</div>'}).join('')}
 if(SPXS.tab==='waiting')body=spxView(k,true).body;
 return {tabs,body,online}}
function spxClassHTML(k){const S=spx(k),nx=nextOf(k),m=classMain(k);
 const up=[S.task].concat(S.tasks.filter(x=>x.due>NOW&&x!==S.task));
 const main='<header class="spa-head"><div><small>'+esc(courseOf(k)+' · '+k.day+' '+hh(k.hour)+' · '+(m.online?'Online':k.room))+'</small><h1 class="spa-h">'+esc(k.name)+'</h1><p class="spa-t">'+esc(k.teacher)+'</p></div><button class="spa-more" data-sppeople aria-label="Class rules">'+ic('ellipsis')+'</button></header>'+
  '<div class="spa-seg" role="tablist">'+m.tabs.map(t=>'<button role="tab" aria-selected="'+(SPXS.tab===t[0])+'" class="'+(SPXS.tab===t[0]?'on':'')+'" data-sptab="'+t[0]+'">'+t[1]+'</button>').join('')+'</div><div class="spx">'+m.body+'</div>';
 const aside='<aside class="spa-side">'+
  '<section class="spa-card"><h3>Next class</h3>'+(nx?'<div class="spa-next"><span class="spa-date"><small>'+DAYS[nx.day]+'</small><b>'+nx.date.getDate()+'</b></span><span><b>'+hh(nx.hour)+' · '+esc(m.online?'Online':k.room)+'</b><small>'+esc(k.teacher)+'</small></span>'+(m.online?'<button class="spill" data-spmeet>'+ic('video')+'Join</button>':'')+'</div>':'<p class="spmut">Nothing booked</p>')+'</section>'+
  '<section class="spa-card"><h3>Upcoming</h3>'+up.slice(0,3).map(x=>'<button class="spa-due" data-cwgo="'+x.id+'"><span>'+esc(x.title)+'</span><small>'+D.fd(x.due)+'</small></button>').join('')+'<button class="lk sm" data-sptab="work">View all</button></section></aside>';
 return '<div class="pg spa-in"><div class="spa-col">'+main+'</div>'+aside+'</div>'+(SPXS.people?spxPeople(k,spxMod()):'')}
spxApp=function(k){return shell('classroom',['Class',k.name],spxClassHTML(k))};

/* ── Space: the community ── */
function cmPost(p,mod,me,kid){const mine=p.by===me,tot=Object.values(p.cheers).reduce((a,b)=>a+b,0)+Object.keys(COMM.mine).filter(x=>x.startsWith(p.id)).length;
 return '<article class="sq'+(p.pinned?' pin':'')+'"><header class="sq-h">'+avS(p.by)+'<span><b>'+esc(mine?'You':p.by)+'</b><small>'+(p.role==='teacher'?'Teacher · ':p.role==='office'?'MAM · ':p.inst?esc(p.inst)+' · ':'')+D.fd(p.at)+'</small></span>'+(p.pinned?'<span class="sq-pin" title="Pinned">'+ic('pin')+'</span>':'')+(mod?'<button class="ap-btn sm" data-cmdown="'+p.id+'" aria-label="More">'+ic('ellipsis')+'</button>':'')+'</header>'+
  (p.text?'<p class="sq-t">'+esc(p.text)+'</p>':'')+spMediaRow(p)+(p.waiting?'<p class="sq-wait">'+ic('clock')+(mod?'Waiting for you':'A quick look first, then everyone sees it')+'</p>':'')+
  (p.waiting?'':'<div class="cm-ch">'+CHEERS.map(c=>{const on=COMM.mine[p.id+c];return '<button class="'+(on?'on':'')+'" data-cmcheer="'+p.id+'|'+c+'" aria-pressed="'+!!on+'">'+esc(c)+'</button>'}).join('')+((mine||mod)&&tot?'<span class="cm-n">'+pl(tot,'cheer')+(mine?' for you':'')+'</span>':'')+'</div>'+
   sqComments(p.comments,me,COMM.open[p.id],'data-cmall','c:'+p.id,kid?'':'<form class="sq-in" data-cmreply="'+p.id+'">'+avS(me)+'<input placeholder="Say something kind" aria-label="Reply"><button aria-label="Send">'+ic('send-horizontal')+'</button></form>'))+'</article>'}
function spaceApp(){if(!SPXS.cls||!clsById(SPXS.cls))SPXS.cls=(portalOf()==='kids'?KCLS():portalOf()==='teach'&&T_CLS[0]?T_CLS[0]:clsById(ME_S.classes[0])).id;const role=spxRole(),mod=spxMod(),me=cmMe(),kid=isKid(),kind=portalOf(),C=COMM;
 const back=role==='admin'?['#classes','Console']:kind==='teach'?['#teach/today','Today']:kind==='kids'?['#kids/home','Home']:['#learn/today','Today'];
 const tab=SPXS.ctab==='waiting'&&mod?'waiting':'feed';
 const vis=C.posts.filter(p=>!p.removed&&(mod||!p.waiting||p.by===me)&&(C.ch==='all'||(C.ch==='q'?!p.media:p.inst===C.ch)));
 const ord=vis.filter(p=>p.pinned).concat(vis.filter(p=>!p.pinned).sort((a,b)=>b.at-a.at));
 let body;
 if(tab==='waiting')body=C.held.map(h=>'<div class="sph"><header>'+avS(h.by)+'<span class="spp-w"><b>'+esc(h.by)+'</b><small>'+esc(h.kind)+' · '+D.fd(h.at)+'</small></span><span class="spc wait">'+esc(h.why)+'</span></header>'+(h.text?'<blockquote>'+esc(h.text)+'</blockquote>':'')+'<div class="sph-a"><button class="u-btn s sm" data-cmheld="'+h.id+'|down">'+ic('x')+'Take down</button><button class="u-btn sm" data-cmheld="'+h.id+'|ok">'+ic('check')+'Let it through</button></div></div>').join('')||'<div class="u-empty"><p>Nothing waiting.</p></div>';
 else body='<div class="cm-chs" role="tablist">'+COMM_CH.map(c=>'<button class="'+(C.ch===c[0]?'on':'')+'" data-cmch="'+c[0]+'">'+c[1]+'</button>').join('')+'</div>'+
  '<form class="spdock" data-cmcomp><div class="spdock-r"><span class="spdock-me">'+avS(me)+'</span><button type="button" class="spdock-p" data-cmrec aria-label="Record">'+ic('mic')+'</button><textarea id="cmq" rows="1" placeholder="'+(kid?'What did you play today?':'Share your playing with everyone at MAM')+'">'+esc(C.draft)+'</textarea><button class="spdock-s" aria-label="Share">'+ic('arrow-up')+'</button></div>'+
   '<div class="spdock-x">'+(C.rec?'<span class="spfile">'+ic('mic')+'Recording<button type="button" data-cmrec aria-label="Remove">'+ic('x')+'</button></span>':'<button type="button" data-cmrec>'+ic('mic')+'Record</button>')+'<button type="button" data-cmrec="v">'+ic('video')+'Video</button><span class="sp"></span><button class="spill spdock-post">Share</button></div></form>'+
  '<div class="sq-list">'+(ord.map(p=>cmPost(p,mod,me,kid)).join('')||'<div class="u-empty"><p>Nobody has shared here yet. Be the first.</p></div>')+'</div>';
 const main='<header class="spa-head"><div><h1 class="spa-h">Space</h1><p class="spa-t">'+(kid?'Share what you play. Cheer your friends on.':'Everyone at MAM, sharing their playing.')+'</p></div><button class="spa-more" data-cmrules aria-label="How the Space works">'+ic('ellipsis')+'</button></header>'+
  (mod?'<div class="spa-seg" role="tablist"><button class="'+(tab==='feed'?'on':'')+'" data-cmtab="feed">Everyone</button><button class="'+(tab==='waiting'?'on':'')+'" data-cmtab="waiting">Waiting'+(C.held.length?' · '+C.held.length:'')+'</button></div>':'')+
  '<div class="pg cmx">'+body+'</div>';
 const ch=C.challenge;
 const aside='<aside class="spa-side"><section class="cm-chal"><small>'+ic('trophy')+'Challenge of the week</small><b>'+esc(ch.title)+'</b><p>'+esc(ch.text)+'</p><div><button class="spill" data-cmjoin>'+(C.joined?ic('check')+'You’re in':'Join in')+'</button><span>Ends '+D.fd(ch.ends)+'</span></div></section>'+
  '<section class="spa-card"><h3>Coming up</h3><div class="spa-next"><span class="spa-date"><small>Sat</small><b>12</b></span><span><b>December showcase</b><small>15:00 · the Hall</small></span></div></section>'+
  '<section class="spa-card"><h3>How the Space works</h3><p class="spmut">'+(kid?'Be kind. Cheer each other on. Teachers read the Space too, just like at the academy.':'Be kind and specific. Cheers aren’t a score: only you see how many you got. Teachers read the Space too.')+'</p></section></aside>';
 spaShell('space',back,main,aside,SPXS.cmrules?'<div class="spsheet-bg" data-cmrules-x><div class="spsheet" role="dialog" aria-modal="true" aria-label="How the Space works"><header><b>The Space</b><button class="spsheet-d" data-cmrules-x>Done</button></header><section class="sprules">'+(mod?SPX_RULES:SPX_RULES_KID).map(r=>'<p>'+ic(r[0])+'<span>'+esc(r[1].replace('Your marks are just for you and your family.','Cheers aren’t a score. Only you see how many you got.'))+'</span></p>').join('')+'</section></div></div>':'');
 document.title='Space · MAM'}

/* routes */
const renderSPA=_render;_render=function(){const [a,b]=location.hash.slice(1).split('/');
 if((a==='space'&&!b)||(['learn','teach','kids'].includes(a)&&b==='space'))return spaceApp();
 if(a==='kids'&&b==='classroom'){const k=KCLS();if(SPXS.cls!==k.id){SPXS.cls=k.id;SPXS.tab='stream'}return shell('classroom',['Class',k.name],spxClassHTML(k))}
 if(a==='learn'&&b==='classroom'){location.replace('#learn/classroom-'+ME_S.classes[0]);return}
 return renderSPA()};
(()=>{const g=PNAV.learn.find(x=>x[0]==='Together');if(g){const i=g[1].findIndex(x=>x[0]==='spaces');if(i>-1)g[1][i]=['space','Space','sparkles'];else g[1].unshift(['space','Space','sparkles'])}else PNAV.learn[0][1].splice(2,0,['space','Space','sparkles'])})();
(()=>{let done=false;PNAV.teach.forEach(g=>{const i=g[1].findIndex(x=>x[0]==='community');if(i>-1){g[1][i]=['space','Space','sparkles'];done=true}});if(!done)PNAV.teach[0][1].splice(2,0,['space','Space','sparkles'])})();
(()=>{const it=PNAV.kids[1][1].find(x=>x[0]==='space');if(it){it[1]='Space';it[2]='sparkles'}PNAV.kids[1][1].splice(0,0,['classroom','Classwork','school'])})();
(()=>{const l=PNAV.learn[0][1].find(x=>x[0]==='classroom');if(l)l[1]='My class';const t=PNAV.teach[0][1].find(x=>x[0]==='classroom');if(t)t[1]='Classes'})();

/* interactions */
document.addEventListener('click',e=>{const t=e.target.closest('[data-cwopen],[data-cwgo],[data-cwhand],[data-cwnew],[data-cwpoll],[data-cmch],[data-cmcheer],[data-cmall],[data-cmrec],[data-cmjoin],[data-cmtab],[data-cmheld],[data-cmdown],[data-cmrules],[data-cmrules-x]');if(!t)return;
 if(t.hasAttribute('data-cmrules-x')&&e.target.closest('.spsheet')&&!e.target.closest('.spsheet-d'))return;
 e.preventDefault();e.stopImmediatePropagation();const d=t.dataset,C=COMM;
 if(d.cwopen){SPXS.cw=SPXS.cw===d.cwopen?null:d.cwopen;return keepScroll(render)}
 if(t.hasAttribute('data-cwpoll')){SPXS.cw=SPXS.cw==='poll'?null:'poll';return keepScroll(render)}
 if(d.cwgo){SPXS.tab='work';SPXS.cw=d.cwgo;render();return setTimeout(()=>{const x=document.querySelector('[data-cwopen="'+d.cwgo+'"]');if(x)x.scrollIntoView({block:'center'})},30)}
 if(d.cwhand){const k=spxK(),S=spx(k),x=[S.task].concat(S.tasks).find(y=>y.id===d.cwhand),me=spxMe(k);
  return Modal.open({title:'Hand in',sub:x.title+' · only '+k.teacher+' and your family see it',fields:[{id:'f',l:'Your recording',type:'select',req:1,v:'audio',opts:[['audio','Audio recording'],['video','Video'],['photo','Photo of my work']]},{id:'n',l:'A note for '+lastName(k.teacher),type:'textarea',ph:'Optional. e.g. Bar 12 is still hard'}],submit:'Hand in',
   onSave:v=>{S.posts.unshift({id:'p'+Date.now(),by:me,at:new Date(NOW),week:x.week||S.week.n,task:x.id,text:v.n||'',media:v.f==='photo'?{kind:'photo'}:{kind:v.f,dur:'0:46'},claps:0,comments:[]});if(typeof SPTS!=='undefined')SPTS.pts+=10;keepScroll(render);toast('Handed in · '+lastName(k.teacher)+' will have a listen')}})}
 if(t.hasAttribute('data-cwnew')){return Dd.open(t,{items:[{id:'a',label:'Assignment',icon:'clipboard-list'},{id:'q',label:'Quick check',icon:'list-checks'},{id:'m',label:'Material',icon:'file-text'}],onPick:id=>setTimeout(()=>{if(id==='a'){const b=document.createElement('button');b.setAttribute('data-spset','');document.querySelector('.spx').appendChild(b);b.click();b.remove()}else if(id==='q'){const b=document.createElement('button');b.setAttribute('data-spnewq','');document.querySelector('.spx').appendChild(b);b.click();b.remove()}else Modal.open({title:'Add a material',sub:'Shows under this week in Classwork',fields:[{id:'t',l:'Title',req:1},{id:'f',l:'File or link',ph:'Upload, or a Google Drive link'}],submit:'Add',onSave:v=>toast('Added · '+v.t)})},0)})}
 if(d.cmch){C.ch=d.cmch;return keepScroll(render)}
 if(d.cmtab){SPXS.ctab=d.cmtab;return keepScroll(render)}
 if(d.cmcheer){const k=d.cmcheer.replace('|','');if(C.mine[k])delete C.mine[k];else C.mine[k]=1;return keepScroll(render)}
 if(d.cmall){d.cmall=d.cmall.replace(/^c:/,'');C.open[d.cmall]=!C.open[d.cmall];return keepScroll(render)}
 if(t.hasAttribute('data-cmrec')){C.rec=d.cmrec==='v'?'video':C.rec?null:'audio';return keepScroll(render)}
 if(t.hasAttribute('data-cmjoin')){C.joined=!C.joined;if(C.joined){C.rec='audio';C.draft='My slowest scale'}keepScroll(render);if(C.joined)toast('You’re in · record yours and share it');return}
 if(d.cmheld){const [id,act]=d.cmheld.split('|');C.held=C.held.filter(h=>h.id!==id);const p=C.posts.find(x=>'h'+x.id===id);if(p){if(act==='ok')p.waiting=false;else p.removed=true}keepScroll(render);return toast(act==='ok'?'Let through · everyone sees it now':'Taken down · they’re told why, kindly')}
 if(d.cmdown){const p=C.posts.find(x=>x.id===d.cmdown);return Dd.open(t,{items:[{id:'pin',label:p.pinned?'Unpin':'Pin to the top',icon:'pin'},{id:'down',label:'Take down',icon:'x',danger:true}],onPick:id=>{if(id==='pin')p.pinned=!p.pinned;else{p.removed=true;toast('Taken down')}keepScroll(render)}})}
 if(t.hasAttribute('data-cmrules'))SPXS.cmrules=true;
 if(t.hasAttribute('data-cmrules-x'))SPXS.cmrules=false;
 keepScroll(render)},true);
document.addEventListener('input',e=>{if(e.target.id==='cmq'){COMM.draft=e.target.value;e.target.style.height='auto';e.target.style.height=Math.min(e.target.scrollHeight,180)+'px'}});
document.addEventListener('keydown',e=>{if(e.target.id!=='cmq'||e.key!=='Enter'||e.shiftKey||e.isComposing)return;e.preventDefault();e.target.form.requestSubmit()});
document.addEventListener('submit',e=>{const f=e.target;if(!f.closest||!(f.matches('[data-cmcomp],[data-cmreply],[data-cwpc]')))return;e.preventDefault();const C=COMM,me=cmMe(),mod=spxMod();
 if(f.matches('[data-cwpc]')){const i=f.querySelector('input');if(!i.value.trim())return;i.value='';return toast('Sent privately to your teacher')}
 if(f.matches('[data-cmcomp]')){const text=C.draft.trim();if(!text&&!C.rec)return toast('Write something or record yourself');const why=!mod&&spxScreen(text),inst=isKid()?courseOf(KCLS()):spxRole()==='student'?courseOf(clsById(ME_S.classes[0])):null;
  const p={id:'c'+Date.now(),by:me,inst,at:new Date(NOW),text,media:C.rec?{kind:C.rec,dur:'0:38'}:null,cheers:{},comments:[],role:spxRole()==='teacher'?'teacher':null};
  const held=why||(C.rec==='video'&&!mod);if(held){p.waiting=true;C.held.unshift({id:'h'+p.id,by:me,kind:C.rec==='video'?'Video':'Post',at:new Date(NOW),text,why:why||'Videos wait for a teacher'})}
  C.posts.unshift(p);C.draft='';C.rec=null;keepScroll(render);return held?toast('Shared. A teacher has a quick look first, then everyone sees it.'):toast('Shared with everyone',()=>{p.removed=true;keepScroll(render)})}
 const p=C.posts.find(x=>x.id===f.dataset.cmreply),i=f.querySelector('input'),v=i.value.trim();if(!v)return;const why=!mod&&spxScreen(v);p.comments.push({by:me,t:v,held:!!why});if(why)C.held.unshift({id:'hc'+Date.now(),by:me,kind:'Reply',at:new Date(NOW),text:v,why});C.open[p.id]=true;keepScroll(render);if(why)toast('Sent. A teacher has a quick look first.')},true);

/* instructor sidebar: the day first, then each class by name, then students, the academy and you.
   Assignments and Gradebook now live inside each class (Classwork and Marks), so they leave the sidebar. */
(()=>{const all={};PNAV.teach.forEach(g=>g[1].forEach(x=>{all[x[0]]=x}));const pick=(k,label,icon)=>{const x=all[k];if(!x)return null;const y=x.slice();if(label)y[1]=label;if(icon)y[2]=icon;delete all[k];return y};
 const top=[pick('today'),pick('classes','Timetable','calendar-days'),pick('marking'),pick('messages')].filter(Boolean);
 const cls=T_CLS.map(c=>['classroom-'+c.id,c.name,SPX_IC[courseOf(c)]||'music']);
 const stu=[pick('students'),pick('register','Who’s here'),pick('notes'),pick('termly'),pick('exams')].filter(Boolean);
 const aca=[pick('space'),pick('recitals'),pick('notices'),pick('resources')].filter(Boolean);
 ['classroom','assignments','gradebook','community'].forEach(k=>delete all[k]);
 const you=PNAV.teach.flatMap(g=>g[1]).filter(x=>all[x[0]]);
 PNAV.teach.length=0;PNAV.teach.push([null,top],['Classes',cls],['Students',stu],['Academy',aca],['You',you])})();

/* threads: reply to a comment, in the Stream and in the Space */
const sqFind=key=>{const [src,rest]=key.split(':'),[pid,ci]=rest.split('.');const post=src==='c'?COMM.posts.find(p=>p.id===pid):spx(spxK()).posts.find(p=>p.id===pid);return post&&post.comments[+ci]};
document.addEventListener('click',e=>{const t=e.target.closest('[data-sqreply]');if(!t)return;e.preventDefault();e.stopImmediatePropagation();SPXS.thread=SPXS.thread===t.dataset.sqreply?null:t.dataset.sqreply;keepScroll(render);setTimeout(()=>{const i=document.querySelector('[data-sqthread="'+SPXS.thread+'"] input');if(i)i.focus()},30)},true);
document.addEventListener('submit',e=>{const f=e.target;if(!f.matches||!f.matches('[data-sqthread]'))return;e.preventDefault();e.stopImmediatePropagation();const c=sqFind(f.dataset.sqthread),i=f.querySelector('input'),v=i.value.trim();if(!v||!c)return;
 const space=f.dataset.sqthread.startsWith('c:'),me=space?cmMe():spxMe(spxK()),why=!spxMod()&&spxScreen(v);(c.replies=c.replies||[]).push({by:me,t:v,held:!!why});
 if(why)(space?COMM.held:spx(spxK()).held).unshift({id:'hr'+Date.now(),by:me,kind:'Reply',at:new Date(NOW),text:v,why});SPXS.thread=null;keepScroll(render);if(why)toast('Sent. A teacher has a quick look first.')},true);
/* the class stream keeps its "view all" working with the prefixed id */
window.addEventListener('click',e=>{const t=e.target.closest('[data-spall^="s:"]');if(!t)return;e.preventDefault();e.stopImmediatePropagation();const S=spx(spxK()),id=t.dataset.spall.slice(2);S.open[id]=!S.open[id];keepScroll(render)},true);

/* many classes: the sidebar shows the next few by their next session, then "All classes" with search */
(()=>{const g=PNAV.teach.find(x=>x[0]==='Classes');if(!g)return;const nextAt=c=>{const s=[0,1].flatMap(w=>sessionsOf(w)).filter(x=>x.cls===c&&endOf(x)>NOW&&!x.cancelled)[0];return s?startOf(s):new Date(9e15)};
 const sorted=T_CLS.slice().sort((a,b)=>nextAt(a)-nextAt(b)),subs=sorted.slice(0,4).map(c=>['classroom-'+c.id,c.name]).concat([['classroom',T_CLS.length>4?'All '+T_CLS.length+' classes':'All classes']]);
 PNAV.teach.splice(PNAV.teach.indexOf(g),1);PNAV.teach[0][1].splice(1,0,['classroom','Classes','school',{subs}])})();
const TCL={q:'',sort:'next'};
function tClassList(){const nx=c=>{const s=[0,1].flatMap(w=>sessionsOf(w)).filter(x=>x.cls===c&&endOf(x)>NOW&&!x.cancelled)[0];return s};
 let L=T_CLS.filter(c=>!TCL.q||(c.name+' '+courseOf(c)+' '+c.room).toLowerCase().includes(TCL.q.toLowerCase()));
 const toMark=c=>spx(c).posts.filter(p=>p.task&&!p.mark&&!p.removed&&!p.waiting).length;
 L=L.slice().sort(TCL.sort==='name'?(a,b)=>a.name.localeCompare(b.name):TCL.sort==='mark'?(a,b)=>toMark(b)-toMark(a):(a,b)=>((nx(a)?startOf(nx(a)):9e15)-(nx(b)?startOf(nx(b)):9e15)));
 const groups={};L.forEach(c=>{const k=TCL.sort==='next'?(nx(c)?(()=>{const d=startOf(nx(c));return d.toDateString()===NOW.toDateString()?'Today':Math.round((d-NOW)/864e5)<7?'This week':'Later'})():'No session booked'):TCL.sort==='name'?courseOf(c):'';(groups[k]=groups[k]||[]).push(c)});
 const rows=Object.keys(groups).map(g=>(g?'<h2 class="tcl-g">'+esc(g)+'<small>'+groups[g].length+'</small></h2>':'')+groups[g].map(c=>{const s=nx(c),S=spx(c),m=toMark(c);
  return '<a class="tcl-r" href="#teach/classroom-'+c.id+'"><span class="tcl-ic">'+ic(SPX_IC[courseOf(c)]||'music')+'</span><span class="tcl-n"><b>'+esc(c.name)+'</b><small>'+esc(c.day+' '+hh(c.hour)+' · '+(c.mode&&c.mode!=='onsite'?'Online':c.room))+'</small></span><span class="tcl-x"><small>Next</small>'+(s?DAYS[s.day]+' '+s.date.getDate()+' · '+hh(s.hour):'—')+'</span><span class="tcl-x"><small>Students</small>'+c.n+' of '+c.cap+'</span><span class="tcl-x"><small>Week '+S.week.n+'</small>'+esc(S.week.title)+'</span><span class="tcl-f">'+(m?'<span class="t3-chip wait">'+ic('pen-line')+m+' to mark</span>':'')+(S.held.length?'<span class="t3-chip wait">'+ic('shield')+S.held.length+' waiting</span>':'')+'</span>'+ic('chevron-right')+'</a>'}).join('')).join('');
 shell('classroom',['Classes'],'<div class="pg">'+head('Classes','')+'<div class="tcl-bar"><label class="tcl-q">'+ic('search')+'<input id="tclq" placeholder="Find a class" value="'+esc(TCL.q)+'" aria-label="Find a class"></label><div class="spa-seg">'+[['next','By next session'],['mark','To mark'],['name','By instrument']].map(x=>'<button class="'+(TCL.sort===x[0]?'on':'')+'" data-tclsort="'+x[0]+'">'+x[1]+'</button>').join('')+'</div><span class="spmut">'+pl(L.length,'class')+'</span></div><div class="tcl">'+(rows||'<div class="u-empty"><p>No class matches “'+esc(TCL.q)+'”.</p></div>')+'</div></div>')}
const renderTCL=_render;_render=function(){const [a,b]=location.hash.slice(1).split('/');if(a==='teach'&&b==='classroom')return tClassList();return renderTCL()};
document.addEventListener('click',e=>{const t=e.target.closest('[data-tclsort]');if(!t)return;e.preventDefault();TCL.sort=t.dataset.tclsort;keepScroll(render)},true);
document.addEventListener('input',e=>{if(e.target.id!=='tclq')return;TCL.q=e.target.value;const pos=e.target.selectionStart;render();const i=document.getElementById('tclq');if(i){i.focus();i.setSelectionRange(pos,pos)}});
