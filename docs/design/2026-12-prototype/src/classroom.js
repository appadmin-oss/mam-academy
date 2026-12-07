/* ── Class space, built on the approved design (MAM · portals and components → "Class space" and "Space tools").
   The same space in every view, inside each portal's own chrome: admin, teacher, student and family.
   Feed · Tasks · Tools, plus Waiting for whoever moderates. The week card carries this week's objectives and the
   task; hand-ins are posts linked to the task; marks are private (classmates see "Reviewed"); there are no private
   messages; phone numbers, links, moving off MAM and unkind words wait for the teacher; student videos wait too.
   From Google Classroom: an "Upcoming" list, work grouped by week, and a weekly summary for guardians. ── */
const SPX={};
const SPX_RULES_KID=[['heart','Be kind. Cheer each other on.'],['music','Share your playing. Mistakes are how we learn.'],['lock','Your marks are just for you and your family.'],['shield-check','Phone numbers and links are kept back, to keep everyone safe.'],['users','Your teacher reads the space too, just like in class.']];
const SPX_RULES=[['eye','The teacher sees everything here.'],['message-circle-off','There are no private messages.'],['lock','Marks are only for you, your family and your teachers.'],['shield-check','Phone numbers, links and unkind words wait for a teacher.']];
const SPX_BANDS=['Not yet','Working','Secure','Strong'];
const spxScreen=t=>{t=t.toLowerCase();if(/(\d[\s-]?){7,}/.test(t))return 'A phone number';if(/https?:|www\.|\.com|\.ng\b/.test(t))return 'A link';if(/add me|snap|whatsapp|dm me|my number/.test(t))return 'Moving off MAM';if(/\b(stupid|rubbish|idiot|ugly|hate you)\b/.test(t))return 'Unkind words';return null};
const spxCrit=k=>({Piano:'Steady pulse · Hands together',Guitar:'Steady pulse · Clean changes',Violin:'Steady pulse · Even bows',Drums:'Steady pulse · Clean fills',Voice:'In tune · Clear words',Theory:'Accuracy · Working shown'})[courseOf(k)]||'Steady pulse · Clean notes';
function spx(k){if(SPX[k.id])return SPX[k.id];const ro=rosterOf(k).map(x=>x.name),T=k.teacher,topic=planOf(k)[CL_WEEK-1],c=spxCrit(k);
 const me=k.id===ME_S.classes[0]?ME_S.name:ro[0],others=ro.filter(n=>n!==me),o1=others[0],o2=others[1]||others[0],o3=others[2]||others[0];
 const S=SPX[k.id]={week:{n:CL_WEEK,step:'Learn · Practise · Show',title:topic,objectives:['Play it slowly, with a steady pulse','Get the tricky bars clean','Play it through for the class'],mine:{}},
  task:{id:'t1',title:courseOf(k)==='Theory'?'Worksheet 7 · cadences':'Record it slowly, all the way through',obj:0,due:D.d(4),crit:c,of:ro.length},
  tasks:[{id:'t0',week:CL_WEEK-1,title:'Bars 1–8, hands separately',obj:0,due:D.d(-3),crit:c,done:ro.length-2,of:ro.length},{id:'tm',week:CL_WEEK-4,title:'Mid-term review',obj:2,due:D.d(-28),crit:c,done:ro.length,of:ro.length}],
  posts:[{id:'p1',by:T,role:'teacher',at:D.d(-1),week:CL_WEEK,pinned:true,text:'This week: '+topic.toLowerCase()+'. Here’s the track to play along with. Slowly first, then a little faster each day.',media:{kind:'audio',dur:'1:12'},claps:5,comments:[{by:o1,t:'Thank you!'},{by:T,t:'Bars 9–16 are the tricky ones. Count out loud.'}]},
   {id:'p2',by:o1,at:D.d(0),week:CL_WEEK,task:'t1',text:'My take. Bar 12 is still hard.',media:{kind:'audio',dur:'0:48'},claps:2,comments:[{by:T,at:'0:24',t:'Lovely here. Keep this tempo.'}]},
   {id:'p3',by:o2,at:D.d(0),week:CL_WEEK,task:'t1',text:'',media:{kind:'audio',dur:'0:52'},claps:1,mark:{a:'Secure',b:'Working',remark:'Good pulse. Slow down for the changes.'},comments:[]},
   {id:'p4',by:'MAM Academy',role:'office',at:D.d(-4),week:CL_WEEK,text:'The December showcase is on Saturday 12 December at 15:00 in the Hall. Dress rehearsal at 12:00 the same day. Bring your card.',claps:8,comments:[]},
   {id:'p5',by:o3,at:D.d(-6),week:CL_WEEK-1,task:'t0',text:'Bars 1–8!',media:{kind:'audio',dur:'0:31'},claps:3,mark:{a:'Strong',b:'Secure',remark:'Lovely and even.'},comments:[]}],
  held:[{id:'h1',by:o2,kind:'Comment',at:D.d(0),text:'add me on whatsapp so we can practise',why:'Moving off MAM'},{id:'h2',by:o3,kind:'Hand-in · video',at:D.d(0),text:'',media:{kind:'video',dur:'1:34'},why:'Videos wait for the teacher'}],
  poll:{q:'Which bars still feel hardest?',opts:[['Bars 1–8',2,[o1,o2]],['Bars 9–16',5,ro.slice(0,5)],['The ending',1,[o3]]]},voted:null,allWeeks:false,open:{},claps:{}};
 if(k.id===ME_S.classes[0]){S.posts.push({id:'p6',by:me,at:D.d(-7),week:CL_WEEK-1,task:'t0',text:'',media:{kind:'audio',dur:'0:40'},claps:2,mark:{a:'Strong',b:'Strong',remark:'Lovely tone. Keep the bass notes ringing.'},comments:[]});S.week.mine={0:true}}
 return S}
const spxDone=(S,t)=>S.posts.filter(p=>p.task===t.id&&!p.removed&&!p.waiting).length;
const spxRole=()=>{const k=portalOf();return k==='teach'?'teacher':k==='learn'||k==='kids'?'student':k==='parent'?'family':'admin'};
const spxMe=k=>{const r=spxRole();return r==='student'?(portalOf()==='kids'?KID.name:ME_S.name):r==='teacher'?ME_T.name:r==='family'?PFAM.guardian:'MAM office'};
const spxMod=()=>['teacher','admin'].includes(spxRole());
const spxKids=()=>PKIDS.map(x=>x.name);
const SPXS={tab:'feed',cls:null,draft:{text:'',files:[],forTask:false},playing:null,down:null};
const avS=n=>'<span class="u-av mav">'+ini(n)+'</span>';
const lastName=n=>n.split(' ').pop();
function spxMedia(p){if(!p.media)return '';const on=SPXS.playing===p.id;
 if(p.media.kind==='audio')return '<div class="spm aud'+(on?' on':'')+'"><button class="spm-p" data-spplay="'+p.id+'" aria-label="'+(on?'Pause':'Play')+'">'+ic(on?'pause':'play')+'</button><span class="spm-w">'+Array.from({length:42},(_,i)=>'<i style="height:'+(24+((i*7+p.id.length*3)%7)*11)+'%"'+(on&&i<16?' class="on"':'')+'></i>').join('')+'</span><small>'+p.media.dur+'</small></div>';
 if(p.media.kind==='video')return '<div class="spm vid'+(on?' on':'')+'"><button class="spm-p" data-spplay="'+p.id+'" aria-label="Play">'+ic(on?'pause':'play')+'</button><small>'+p.media.dur+'</small></div>';
 return '<div class="spm photo">'+ic('image')+'<small>Photo</small></div>'}
function spxPost(k,S,p){const role=spxRole(),me=spxMe(k),mine=p.by===me,kid=role==='family'&&spxKids().includes(p.by),mod=spxMod();
 const vc=p.comments.filter(c=>!c.held||mod||c.by===me),name=mine?'You':p.by,cmAll=S.open[p.id],cms=cmAll?vc:vc.slice(-1),showMark=p.mark&&(mod||mine||kid);
 const chips=[p.waiting?'<span class="spc wait">'+ic('clock')+(mod?(p.held?'Held · '+esc(p.held):'Waiting for you'):'A quick look first, then everyone sees it')+'</span>':'',
  p.task&&!p.waiting?(p.mark?(!showMark?'<span class="spc ok">'+ic('circle-check')+'Reviewed</span>':''):(mod?'<button class="spc wait" data-spmark="'+p.id+'">'+ic('pen-line')+'Mark</button>':'<span class="spc">'+ic('inbox')+'Handed in</span>')):''].join('');
 return '<article class="spp'+(p.pinned?' pin':'')+'" data-post="'+p.id+'"><header>'+avS(p.by)+'<span class="spp-w"><b>'+esc(name)+'</b>'+(p.role==='teacher'?'<em>Teacher</em>':p.role==='office'?'<em>Office</em>':'')+'<small>'+D.fd(p.at)+(p.task?' · hand-in':'')+(p.pinned?' · pinned':'')+'</small></span>'+(role!=='family'?'<button class="ap-btn sm" data-spmenu="'+p.id+'" aria-label="More">'+ic('ellipsis')+'</button>':'')+'</header>'+
  (p.text?'<p>'+esc(p.text)+'</p>':'')+spxMedia(p)+(chips?'<div class="spcs">'+chips+'</div>':'')+
  (showMark?'<div class="spmark">'+ic('lock')+'<span><b>'+esc(p.mark.a)+' · '+esc(p.mark.b)+'</b><small>'+esc(S.task.crit)+'</small><small class="r">'+esc(p.mark.remark)+'</small></span>'+(mine&&role==='student'?'<button class="lk sm" data-spreply="'+p.id+'">Reply</button>':'')+'</div>':'')+
  (!p.waiting?'<footer><button class="spf'+(S.claps[p.id]?' on':'')+'" data-spclap="'+p.id+'" aria-pressed="'+!!S.claps[p.id]+'" aria-label="Applaud"'+(role==='family'?' disabled':'')+'>'+ic('hand-heart')+((p.claps+(S.claps[p.id]?1:0))||'')+'</button><button class="spf" data-spcm="'+p.id+'" aria-label="Comment">'+ic('message-circle')+(vc.length||'')+'</button></footer>':'')+
  (!cmAll&&vc.length>1?'<button class="lk sm spall" data-spall="'+p.id+'">View all '+vc.length+' comments</button>':'')+
  (cms.length?'<div class="spcm">'+cms.map(c=>'<div>'+avS(c.by)+'<span><b>'+esc(c.by===me?'You':c.by)+'</b> '+(c.at?'<time>'+esc(c.at)+'</time> ':'')+esc(c.t)+(c.held?' <em>· a quick look first</em>':'')+'</span></div>').join('')+'</div>':'')+
  (!p.waiting&&role!=='family'?'<form class="spr" data-spreplyf="'+p.id+'"><input placeholder="'+(p.media?'Add a comment, or a time like 0:24':'Add a comment')+'" aria-label="Comment"><button aria-label="Send">'+ic('arrow-up')+'</button></form>':'')+'</article>'}
function spxView(k,sep){const S=spx(k),role=spxRole(),mod=spxMod(),me=spxMe(k),tab=SPXS.tab,nx=nextOf(k),online=k.mode&&k.mode!=='onsite',teach=lastName(k.teacher);
 const tabs=[['feed','Feed'],['tasks','Tasks'],['tools','Tools']].concat(mod?[['waiting','Waiting'+(S.held.length?' · '+S.held.length:'')]]:[]).concat([['about','About']]);
 const top='<header class="spxh"><div><small>'+esc(courseOf(k)+' · '+k.day+' '+hh(k.hour)+' · '+k.room)+'</small><h1>'+esc(k.name)+'</h1><p>'+esc(k.teacher)+(nx?' · next class '+DAYS[nx.day]+' '+nx.date.getDate()+' '+nx.date.toLocaleDateString('en-GB',{month:'short'})+' '+hh(nx.hour):'')+'</p></div><div class="spxh-a">'+(online?'<button class="u-btn" data-spmeet>'+ic('video')+'Join class</button>':'')+(mod&&S.held.length?'<button class="spxh-w" data-sptab="waiting">'+ic('inbox')+S.held.length+' waiting</button>':'')+'</div></header>'+
  '<nav class="tabs spx-tabs" role="tablist">'+tabs.map(t=>'<a class="tab'+(tab===t[0]?' on':'')+'" role="tab" aria-selected="'+(tab===t[0])+'" href="javascript:void 0" data-sptab="'+t[0]+'">'+t[1]+'</a>').join('')+'</nav>';
 const t=S.task,done=spxDone(S,t),myHand=S.posts.find(p=>p.task===t.id&&p.by===me&&!p.removed);
 const weekCard='<section class="spw"><small>Week '+S.week.n+' · '+esc(S.week.step)+'</small><b>'+esc(S.week.title)+'</b><ol>'+S.week.objectives.map((o,i)=>'<li>'+(role==='student'?'<button class="spchk'+(S.week.mine[i]?' on':'')+'" data-spobj="'+i+'" aria-pressed="'+!!S.week.mine[i]+'" aria-label="Done">'+(S.week.mine[i]?ic('check'):'')+'</button>':'<span class="spn">'+(i+1)+'</span>')+'<span class="'+(role==='student'&&S.week.mine[i]?'done':'')+'">'+esc(o)+'</span></li>').join('')+'</ol>'+
  '<div class="spt"><span class="spt-i">'+ic('pin')+'</span><span><b>'+esc(t.title)+'</b><small>Due '+D.fd(t.due)+' · objective '+(t.obj+1)+'</small></span></div>'+
  '<div class="sppr"><i style="width:'+Math.round(done/t.of*100)+'%"></i></div><p class="spmut">'+done+' of '+t.of+' handed in</p>'+
  (role==='student'?(myHand?'<button class="u-btn s sm wide" disabled>'+ic('circle-check')+(myHand.waiting?'Waiting for '+esc(teach):'Handed in')+'</button>':'<button class="u-btn sm wide" data-sphand>'+ic('upload')+'Hand in</button>'):mod?'<div class="sp2"><button class="u-btn s sm" data-sptab="tasks">'+ic('inbox')+'Hand-ins</button><button class="u-btn s sm" data-spremind>'+ic('bell')+'Remind '+(t.of-done)+'</button></div>':spxKids().filter(n=>rosterOf(k).some(x=>x.name===n)).map(n=>{const h=S.posts.find(p=>p.task===t.id&&p.by===n);return '<p class="spmut">'+esc(n.split(' ')[0])+': '+(h?(h.mark?'marked':'handed in'):'not handed in yet')+'</p>'}).join(''))+'</section>';
 const upcoming='<section class="spside-c"><h3>Upcoming</h3>'+[t].concat(S.tasks.filter(x=>x.due>NOW)).map(x=>'<button class="spup" data-sptab="tasks"><small>Due '+D.fd(x.due)+'</small><b>'+esc(x.title)+'</b></button>').join('')+'</section>'+(role==='family'?'<section class="spside-c"><h3>Weekly summary</h3><p class="spmut">Every Friday by email and WhatsApp: what’s due, what’s missing and new marks.</p></section>':'');
 let body='';
 if(tab==='feed'){const vis=S.posts.filter(p=>!p.removed&&(mod||!p.waiting||p.by===me)),list=vis.filter(p=>S.allWeeks||p.week===S.week.n),older=vis.length-list.length;
  const ord=list.filter(p=>p.pinned).concat(list.filter(p=>!p.pinned).sort((a,b)=>b.at-a.at)),d=SPXS.draft;
  body='<div class="spx-grid"><div class="spx-main">'+(role!=='family'?'<form class="spcomp" data-spcomp>'+avS(me)+'<div class="spcomp-b"><textarea id="spq" rows="1" placeholder="'+(mod?'Write to the class…':'Share your playing, or ask a question…')+'">'+esc(d.text)+'</textarea>'+
   (d.files.length?'<div class="spfiles">'+d.files.map((f,i)=>'<span>'+ic(f==='video'?'video':f==='audio'?'mic':'image')+(f==='audio'?'Recording':f==='video'?'Video':'Photo')+'<button type="button" data-sprm="'+i+'" aria-label="Remove">'+ic('x')+'</button></span>').join('')+'</div>':'')+
   '<div class="spcomp-a"><button type="button" data-spatt="audio">'+ic('mic')+'Audio</button><button type="button" data-spatt="video">'+ic('video')+'Video</button><button type="button" data-spatt="photo">'+ic('image')+'Photo</button>'+(role==='student'&&!myHand?'<label class="sptog"><input type="checkbox" data-spfor'+(d.forTask?' checked':'')+'><span>Hand in for the task</span></label>':'')+'<span class="sp"></span><button class="u-btn sm" type="submit">'+(d.forTask?'Hand in':'Post')+'</button></div><p class="spsafe">'+ic('shield-check')+'Phone numbers, links and unkind words wait for '+esc(teach)+'.'+(role==='student'?' Videos wait too.':'')+'</p></div></form>':'<p class="spnote">'+ic('eye')+'You can read the space and see your child’s marks. Only teachers and students post here.</p>')+
   (ord.map(p=>spxPost(k,S,p)).join('')||'<div class="u-empty"><p>Nothing here yet this week.</p></div>')+
   (older?'<button class="spmore" data-spweeks>'+ic('chevron-down')+'Earlier weeks · '+older+'</button>':S.allWeeks?'<button class="spmore" data-spweeks>'+ic('chevron-up')+'Only this week</button>':'')+'</div><aside class="spx-side">'+weekCard+upcoming+'</aside></div>'}
 if(tab==='tasks'){const all=[S.task].concat(S.tasks),weeks=[...new Set(all.map(x=>x.week||S.week.n))].sort((a,b)=>b-a);
  const mineFor=x=>{const h=S.posts.find(p=>p.task===x.id&&p.by===me&&!p.removed);return h?(h.mark?'Marked · '+h.mark.a:h.waiting?'Waiting for '+teach:'Handed in'):(x.due<NOW?'Missing':'Not handed in yet')};
  body='<p class="spnote">'+ic('book-open')+'Every task belongs to a week of the plan and one of its objectives.</p>'+weeks.map(w=>'<section class="sptw"><h2>Week '+w+(w===S.week.n?' · '+esc(S.week.title)+' · now':'')+'</h2>'+all.filter(x=>(x.week||S.week.n)===w).map(x=>{const dn=x===S.task?spxDone(S,x):x.done,st=role==='student'?mineFor(x):'';
   return '<div class="sptr"><span class="spt-i">'+ic(x===S.task?'pin':'clipboard-list')+'</span><span><b>'+esc(x.title)+'</b><small>'+esc(S.week.objectives[x.obj])+' · marked on '+esc(x.crit)+'</small></span><span class="sptr-r">'+(role==='student'?'<span class="cr-st '+(/Marked|Handed/.test(st)?'ok':st==='Missing'?'bad':'wait')+'">'+esc(st)+'</span>'+(x===S.task&&st==='Not handed in yet'?'<button class="u-btn sm" data-sphand>Hand in</button>':''):'<span class="spmut">Due '+D.fd(x.due)+' · '+dn+' of '+x.of+'</span>')+'</span></div>'}).join('')+'</section>').join('');
  if(mod){const hand=S.posts.filter(p=>p.task===S.task.id&&!p.removed);
   body+='<section class="sptw"><h2>Hand-ins for “'+esc(S.task.title)+'”</h2>'+(hand.map(p=>'<div class="sptr">'+avS(p.by)+'<span><b>'+esc(p.by)+'</b><small>'+(p.waiting?'Waiting for your review':p.mark?'Marked · '+esc(p.mark.a)+' · '+esc(p.mark.b):'To mark')+'</small></span><span class="sptr-r">'+(p.mark?ic('circle-check'):p.waiting?'<button class="u-btn s sm" data-sptab="waiting">Review</button>':'<button class="u-btn sm" data-spmark="'+p.id+'">'+ic('headphones')+'Listen and mark</button>')+'</span></div>').join('')||'<p class="spmut">None yet.</p>')+'</section>'+
    '<section class="sptw"><h2>Set a new task</h2><button class="u-btn sm" data-spset>'+ic('plus')+'Set a task for '+pl(S.task.of,'student')+'</button></section>'}
  else body+='<p class="spnote">'+ic('lock')+'Marks are yours, your family’s and your teachers’. Classmates see “Reviewed”.</p>'}
 if(tab==='tools'){const tot=S.poll.opts.reduce((a,o)=>a+o[1],0);
  body='<div class="spx-grid"><div class="spx-main"><section class="spq"><small>'+ic('list-checks')+'Quick check · '+tot+' of '+S.task.of+' answered</small><b>'+esc(S.poll.q)+'</b>'+S.poll.opts.map((o,i)=>{const pc=Math.round(o[1]/Math.max(1,tot)*100),mine=S.voted===i,show=S.voted!==null||role!=='student';return '<button class="spo'+(mine?' on':'')+'" data-spvote="'+i+'"'+(role!=='student'||S.voted!==null?' disabled':'')+'><i style="width:'+(show?pc:0)+'%"></i><span>'+esc(o[0])+(mine?' · your answer':'')+'</span><small>'+(show?pc+'%':'')+'</small>'+(mod?'<em>'+esc(o[2].map(n=>n.split(' ')[0]).join(', '))+'</em>':'')+'</button>'}).join('')+
   '<p class="spmut">'+(mod?'Only you see who chose what.':'Everyone sees the totals, never names. '+esc(teach)+' sees your answer so they can help.')+'</p>'+(mod?'<button class="lk sm" data-spnewq>'+ic('plus')+'Ask a new quick check</button>':'')+'</section>'+
   '<div class="sptools">'+[['music-4','Score','Comment on a bar · a layer for each part'],['users','Ensemble','Parts recorded alone, mixed by '+teach],['mic','Record','Over the track, with takes'],['folder-open','Library','This week’s sheets and recordings']].map(x=>'<button class="sptl" data-sptool="'+x[1]+'"><span>'+ic(x[0])+'</span><b>'+x[1]+'</b><small>'+esc(x[2])+'</small></button>').join('')+'</div></div><aside class="spx-side">'+weekCard+'</aside></div>'}
 if(tab==='waiting'&&mod){body='<p class="spnote">'+ic('info')+'Held until you decide. The author sees it as waiting.</p>'+(S.held.map(h=>'<div class="sph"><header>'+avS(h.by)+'<span class="spp-w"><b>'+esc(h.by)+'</b><small>'+esc(h.kind)+' · '+D.fd(h.at)+'</small></span><span class="spc wait">'+esc(h.why)+'</span></header>'+(h.text?'<blockquote>'+esc(h.text)+'</blockquote>':'')+spxMedia({id:h.id,media:h.media})+
   (SPXS.down===h.id?'<div class="sph-why"><b>Why is it coming down? '+esc(h.by.split(' ')[0])+' is told.</b><span>'+['Shares private details','Unkind','Off topic'].map(w=>'<button class="u-btn s sm" data-spdownwhy="'+h.id+'|'+w+'">'+w+'</button>').join('')+'</span></div>':'<div class="sph-a"><button class="u-btn s sm" data-spdown="'+h.id+'">'+ic('x')+'Take down</button><button class="u-btn sm" data-spok="'+h.id+'">'+ic('check')+'Let it through</button></div>')+'</div>').join('')||'<div class="u-empty"><p>Nothing waiting. The room is clear.</p></div>')}
 if(tab==='about'){const ro=rosterOf(k);body='<div class="spx-grid"><div class="spx-main"><section class="sprules">'+SPX_RULES.map(r=>'<p>'+ic(r[0])+'<span>'+esc(r[1])+'</span></p>').join('')+'</section><h2 class="sph2">'+pl(ro.length,'student')+' · 1 teacher</h2><div class="spmem"><div>'+avS(k.teacher)+'<b>'+esc(k.teacher)+'</b><small>Teacher</small></div>'+ro.map(x=>'<div>'+avS(x.name)+'<b>'+esc(x.name)+'</b><small>Student'+(mod&&x.stu?' · '+esc((famById(x.stu.fam)||{}).guardian||'')+' gets the weekly summary':'')+'</small></div>').join('')+'</div><p class="spnote">'+ic('users')+'Families read their own child’s posts and marks.</p></div><aside class="spx-side">'+upcoming+'</aside></div>'}
 return sep?{tabs,body}:'<div class="pg spx">'+top+body+'</div>'}

/* routes: admin #classroom/k4 · teacher #teach/classroom-k1 · student #learn/classroom · family #parent/classroom-k4 */
const renderSPX=_render;_render=function(){const [a,b]=location.hash.slice(1).split('/');let k=null,page=null,crumbs=null,list=false;
 if(a==='classroom'&&b){k=clsById(b);page='classes';crumbs=['Classes',k&&k.name,'Class']}
 else if(a==='teach'&&b&&b.startsWith('classroom')){const id=b.split('-')[1];if(id)k=clsById(id);else list=true;page=id?'classroom-'+id:'classroom';crumbs=['Classes'].concat(k?[k.name]:[])}
 else if(a==='learn'&&b&&b.startsWith('classroom')){k=clsById(b.split('-')[1]||ME_S.classes[0]);page='classroom';crumbs=['My class']}
 else if(a==='parent'&&b&&b.startsWith('classroom')){k=clsById(b.split('-')[1]||PKIDS[0].classes[0]);page='classroom-'+PKIDS[0].classes[0];crumbs=['Class space',k.name]}
 else return renderSPX();
 if(list)return shell('classroom',['Classes'],'<div class="pg">'+head('Classes','')+'<div class="cr-cards">'+T_CLS.map(c=>{const S=spx(c),toMark=S.posts.filter(p=>p.task&&!p.mark&&!p.removed&&!p.waiting).length;return '<a class="cr-cardl" href="#teach/classroom-'+c.id+'"><b>'+esc(c.name)+'</b><small>'+esc(c.day+' '+hh(c.hour)+' · '+c.room)+'</small><span>'+(S.held.length?S.held.length+' waiting · ':'')+(toMark?pl(toMark,'hand-in')+' to mark':'Nothing to mark')+'</span></a>'}).join('')+'</div></div>');
 if(!k)return renderSPX();
 if(SPXS.cls!==k.id){SPXS.cls=k.id;SPXS.tab='feed';SPXS.draft={text:'',files:[],forTask:false}}
 if(spxRole()!=='family'){let h=spxClassHTML(k);if(spxRole()==='admin')h='<a class="tb-back" href="#classes/'+k.id+'">'+ic('arrow-left')+'Class record</a>'+h;return shell(page,crumbs.filter(Boolean),h)}
 let html=spxView(k);if(spxRole()==='admin')html=html.replace('<div class="pg spx">','<div class="pg spx"><a class="tb-back" href="#classes/'+k.id+'">'+ic('arrow-left')+'Class record</a>');
 if(spxRole()==='family'&&PKIDS.length>1)html=html.replace('<div class="pg spx">','<div class="pg spx"><div class="cr-kids">'+PKIDS.map(x=>'<a class="'+(x.classes[0]===k.id?'on':'')+'" href="#parent/classroom-'+x.classes[0]+'">'+esc(x.first)+' · '+esc(clsById(x.classes[0]).name)+'</a>').join('')+'</div>');
 shell(page,crumbs.filter(Boolean),html)};

/* interactions */
const spxK=()=>clsById(SPXS.cls);
window.addEventListener('click',e=>{const t=e.target.closest('[data-sptab],[data-spplay],[data-spclap],[data-spcm],[data-spall],[data-spweeks],[data-spobj],[data-sphand],[data-spremind],[data-spmark],[data-spatt],[data-sprm],[data-spvote],[data-sptool],[data-spok],[data-spdown],[data-spdownwhy],[data-spmeet],[data-spmenu],[data-spset],[data-spnewq],[data-spreply]');if(!t||!document.querySelector('.spx'))return;
 e.preventDefault();e.stopImmediatePropagation();const k=spxK(),S=spx(k),d=t.dataset,me=spxMe(k),post=id=>S.posts.find(p=>p.id===id),teach=lastName(k.teacher);
 if(d.sptab){SPXS.tab=d.sptab;return keepScroll(render)}
 if(d.spplay){SPXS.playing=SPXS.playing===d.spplay?null:d.spplay;return keepScroll(render)}
 if(d.spclap){S.claps[d.spclap]=!S.claps[d.spclap];return keepScroll(render)}
 if(d.spcm){const i=document.querySelector('[data-spreplyf="'+d.spcm+'"] input');if(i)i.focus();return}
 if(d.spall){S.open[d.spall]=!S.open[d.spall];return keepScroll(render)}
 if(t.hasAttribute('data-spweeks')){S.allWeeks=!S.allWeeks;return keepScroll(render)}
 if(d.spobj!=null){S.week.mine[d.spobj]=!S.week.mine[d.spobj];keepScroll(render);if(S.week.mine[d.spobj])toast('Ticked · '+teach+' sees how the class is getting on');return}
 if(t.hasAttribute('data-sphand')){SPXS.tab='feed';SPXS.draft.forTask=true;if(!SPXS.draft.files.length)SPXS.draft.files.push('audio');keepScroll(render);setTimeout(()=>{const q=document.getElementById('spq');if(q){q.focus();q.scrollIntoView({block:'center'})}},40);return}
 if(t.hasAttribute('data-spremind'))return toast('Reminder sent to '+pl(S.task.of-spxDone(S,S.task),'student')+' and their families');
 if(d.spatt){if(SPXS.draft.files.length>=4)return toast('Up to four files');SPXS.draft.files.push(d.spatt);return keepScroll(render)}
 if(d.sprm!=null){SPXS.draft.files.splice(+d.sprm,1);return keepScroll(render)}
 if(d.spvote!=null){if(S.voted!==null)return;const o=S.poll.opts[+d.spvote];o[1]++;o[2].push(me);S.voted=+d.spvote;return keepScroll(render)}
 if(d.sptool){if(d.sptool==='Library')return Modal.open({title:'Library · week '+S.week.n,sub:k.name,introHtml:'<ul class="g2-l pl">'+[['file-text','Practice sheet · week '+S.week.n+'.pdf'],['audio-lines','The track · '+S.week.title],['audio-lines','How it should sound · '+teach],['file-text','Showcase running order.pdf']].map(x=>'<li>'+ic(x[0])+'<span><b>'+esc(x[1])+'</b></span></li>').join('')+'</ul>',fields:[],submit:'Close',onSave:()=>{}});return toast(d.sptool+' opens full screen here')}
 if(d.spok){const h=S.held.find(x=>x.id===d.spok);S.held=S.held.filter(x=>x!==h);const p=S.posts.find(x=>'h'+x.id===h.id);if(p){p.waiting=false;p.held=null}else if(h.media)S.posts.unshift({id:'p'+Date.now(),by:h.by,at:h.at,week:S.week.n,task:/Hand-in/.test(h.kind)?S.task.id:null,text:h.text,media:h.media,claps:0,comments:[]});keepScroll(render);return toast('Let through · everyone can see it now')}
 if(d.spdown){SPXS.down=d.spdown;return keepScroll(render)}
 if(d.spdownwhy){const [id,why]=d.spdownwhy.split('|'),h=S.held.find(x=>x.id===id);S.held=S.held.filter(x=>x!==h);const p=S.posts.find(x=>'h'+x.id===h.id);if(p)p.removed=true;SPXS.down=null;keepScroll(render);return toast('Taken down: '+why.toLowerCase()+'. '+h.by.split(' ')[0]+' is told.')}
 if(t.hasAttribute('data-spmeet')){try{window.open('https://meet.google.com/','_blank','noopener')}catch(_){}return toast('Opening the class on Google Meet…')}
 if(d.spmark){const p=post(d.spmark),cr=S.task.crit.split(' · ');return Modal.open({title:'Mark '+p.by,sub:'Only '+p.by.split(' ')[0]+', their family and teachers see this. Classmates see “Reviewed”.',introHtml:p.media?'<div class="aud"><button class="ap-btn" aria-label="Play">'+ic('play')+'</button><div class="aud-w">'+Array.from({length:40},(_,i)=>'<i style="height:'+(20+Math.abs(Math.sin(i*1.7))*80)+'%"></i>').join('')+'</div><small>'+p.media.dur+'</small></div>':'',
  fields:[{id:'a',l:cr[0],type:'select',req:1,half:1,v:'Secure',opts:SPX_BANDS},{id:'b',l:cr[1]||'Overall',type:'select',req:1,half:1,v:'Working',opts:SPX_BANDS},{id:'r',l:'A line for '+p.by.split(' ')[0]+' and family',type:'textarea',req:1,ph:'One thing that went well, one to try next'}],submit:'Send',onSave:v=>{p.mark={a:v.a,b:v.b,remark:v.r};keepScroll(render);toast('Marked · '+p.by.split(' ')[0]+' and their family have been told')}})}
 if(d.spreply)return Modal.open({title:'Reply to '+k.teacher,sub:'About your mark. Your family sees this too.',fields:[{id:'r',l:'Your reply',type:'textarea',req:1}],submit:'Send',onSave:()=>toast('Sent · '+teach+' sees it with your hand-in')});
 if(d.spmenu){const p=post(d.spmenu),mod=spxMod(),mine=p.by===me,items=(mod?[{id:'pin',label:p.pinned?'Unpin':'Pin to the top',icon:'pin'},p.task&&!p.mark&&!p.waiting?{id:'mark',label:'Mark',icon:'pen-line'}:null,{id:'down',label:'Take down',icon:'x',danger:true}]:mine?[{id:'del',label:'Delete',icon:'trash-2',danger:true}]:[{id:'report',label:'Report',icon:'flag',danger:true}]).filter(Boolean);
  return Dd.open(t,{items,onPick:id=>{if(id==='pin'){p.pinned=!p.pinned;keepScroll(render);toast(p.pinned?'Pinned to the top':'Unpinned')}else if(id==='mark'){setTimeout(()=>{const b=document.querySelector('[data-spmark="'+p.id+'"]');if(b)b.click()},0)}else if(id==='down'||id==='del'){p.removed=true;keepScroll(render);toast(id==='down'?'Taken down · '+p.by.split(' ')[0]+' is told why':'Deleted',()=>{p.removed=false;keepScroll(render)})}else toast('Thanks. '+teach+' will look at it. Three reports hold a post straight away.')}})}
 if(t.hasAttribute('data-spset'))return Modal.open({title:'Set a task',sub:k.name+' · week '+S.week.n,fields:[{id:'t',l:'Task',req:1,ph:'e.g. C major scale, hands together'},{id:'o',l:'Objective',type:'select',req:1,opts:S.week.objectives.map((o,i)=>[String(i),(i+1)+'. '+o])},{id:'d',l:'Due',type:'select',req:1,v:'4',opts:[['2','Wed 9 Dec'],['4','Fri 11 Dec'],['7','Mon 14 Dec']]}],submit:'Set for '+pl(S.task.of,'student'),
  onSave:v=>{S.tasks.unshift(Object.assign({},S.task,{week:S.week.n,done:spxDone(S,S.task)}));S.task={id:'t'+Date.now(),title:v.t,obj:+v.o,due:D.d(+v.d),crit:S.task.crit,of:S.task.of};SPXS.tab='feed';keepScroll(render);toast('Task set · the class has been told')}});
 if(t.hasAttribute('data-spnewq'))return Modal.open({title:'Ask a quick check',fields:[{id:'q',l:'Question',req:1},{id:'a',l:'Answers, one per line',type:'textarea',req:1,v:'Yes\nNot yet\nI need help'}],submit:'Ask',onSave:v=>{S.poll={q:v.q,opts:v.a.split('\n').map(x=>x.trim()).filter(Boolean).map(x=>[x,0,[]])};S.voted=null;keepScroll(render);toast('Asked · answers come in live')}})
},true);
document.addEventListener('change',e=>{if(e.target.matches('[data-spfor]')){SPXS.draft.forTask=e.target.checked;keepScroll(render)}});
document.addEventListener('input',e=>{if(e.target.id==='spq'){SPXS.draft.text=e.target.value;e.target.style.height='auto';e.target.style.height=Math.min(e.target.scrollHeight,180)+'px'}});
document.addEventListener('submit',e=>{const f=e.target;if(!f.closest||!f.closest('.spx'))return;e.preventDefault();const k=spxK(),S=spx(k),role=spxRole(),me=spxMe(k),mod=spxMod(),teach=lastName(k.teacher);
 if(f.matches('[data-spcomp]')){const d=SPXS.draft,text=d.text.trim();if(!text&&!d.files.length)return toast('Write something or add a file');
  const why=!mod&&spxScreen(text),vid=d.files.includes('video'),media=vid?{kind:'video',dur:'1:34'}:d.files.includes('audio')?{kind:'audio',dur:'0:'+(30+text.length%25)}:d.files.includes('photo')?{kind:'photo'}:null;
  const p={id:'p'+Date.now(),by:me,role:mod?(role==='teacher'?'teacher':'office'):null,at:new Date(NOW),week:S.week.n,task:d.forTask?S.task.id:null,text,media,claps:0,comments:[]};
  if(why){p.held=why;p.waiting=true;S.held.unshift({id:'h'+p.id,by:me,kind:d.forTask?'Hand-in':'Post',at:new Date(NOW),text,media,why});toast(mod?'Held':'Sent. '+teach+' has a quick look first, then everyone sees it.')}
  else if(vid&&role==='student'){p.waiting=true;S.held.unshift({id:'h'+p.id,by:me,kind:d.forTask?'Hand-in · video':'Video',at:new Date(NOW),text,media,why:'Videos wait for the teacher'});toast(d.forTask?'Handed in. '+teach+' has a quick look first.':'Sent. '+teach+' has a quick look first, then everyone sees it.')}
  else toast(d.forTask?'Handed in · +10 points':'Posted',()=>{p.removed=true;keepScroll(render)});
  if(d.forTask&&role==='student'){SPTS.pts+=10;if(SUBS_S[0])SUBS_S[0].st='handed'}
  S.posts.unshift(p);SPXS.draft={text:'',files:[],forTask:false};return keepScroll(render)}
 if(f.matches('[data-spreplyf]')){const inp=f.querySelector('input'),v=inp.value.trim();if(!v)return;const p=S.posts.find(x=>x.id===f.dataset.spreplyf),m=v.match(/^(\d{1,2}:\d{2})\s+(.*)$/),why=!mod&&spxScreen(v);
  p.comments.push({by:me,t:m?m[2]:v,at:m?m[1]:'',held:!!why});if(why){S.held.unshift({id:'hc'+Date.now(),by:me,kind:'Comment',at:new Date(NOW),text:v,why});toast('Sent. '+teach+' has a quick look first.')}
  S.open[p.id]=true;keepScroll(render);const i=document.querySelector('[data-spreplyf="'+p.id+'"] input');if(i)i.focus()}},true);
document.addEventListener('keydown',e=>{if(e.target.id!=='spq'||e.key!=='Enter'||e.shiftKey||e.isComposing)return;e.preventDefault();e.target.form.requestSubmit()});

/* entry points, the same idea in every view */
PNAV.learn[0][1].splice(1,0,['classroom','My class','school']);
PNAV.teach[0][1].splice(1,0,['classroom','Class spaces','school']);
PNAV.parent[0][1].splice(2,0,['classroom-'+PKIDS[0].classes[0],'Class space','school']);
PACT.classes['Open the class space']=k=>{location.hash='classroom/'+k.id};
const clPanelSP=COLL.classes.panel;COLL.classes.panel=k=>{const p=clPanelSP(k);p.actions.splice(1,0,['Open the class space','school']);return p};
const clBriefSP=COLL.classes.brief;COLL.classes.brief=k=>{const b=clBriefSP(k);b.actions=COLL.classes.panel(k).actions;return b};
/* held posts in every class space count on the admin Community item */
SEC_N.communityg=(f=>()=>f()+D.classes.reduce((n,k)=>n+(SPX[k.id]?SPX[k.id].held.length:0),0))(SEC_N.communityg||(()=>0));

/* the space as a place of its own, laid out like the Class space boards: back link and ⋯, the class name, a segmented
   control, the week card, the feed and a composer docked at the bottom. People and the house rules live in a sheet behind ⋯.
   Families keep the space inside their portal. */
function spxWeek(k,S,role,mod){const t=S.task,done=spxDone(S,t),me=spxMe(k),myHand=S.posts.find(p=>p.task===t.id&&p.by===me&&!p.removed),open=SPXS.wk!==false;
 const n=S.week.objectives.length,got=role==='student'?Object.values(S.week.mine).filter(Boolean).length:done,of=role==='student'?n:t.of,R=15,C=2*Math.PI*R;
 const ring='<span class="spr-ring" aria-label="'+got+' of '+of+'"><svg viewBox="0 0 40 40"><circle cx="20" cy="20" r="'+R+'"/>'+(got?'<circle class="on" cx="20" cy="20" r="'+R+'" stroke-dasharray="'+(C*got/Math.max(1,of)).toFixed(1)+' '+C.toFixed(1)+'"/>':'')+'</svg><b>'+got+'/'+of+'</b></span>';
 return '<section class="spwk"><div class="spwk-h"><span><small>Week '+S.week.n+' · '+esc(S.week.step)+'</small><b>'+esc(S.week.title)+'</b></span>'+ring+'<button class="ap-btn sm" data-spwk aria-expanded="'+open+'" aria-label="'+(open?'Hide':'Show')+' the week">'+ic(open?'chevron-up':'chevron-down')+'</button></div>'+
  (open?'<ul class="spwk-o">'+S.week.objectives.map((o,i)=>'<li>'+(role==='student'?'<button class="spchk'+(S.week.mine[i]?' on':'')+'" data-spobj="'+i+'" aria-pressed="'+!!S.week.mine[i]+'" aria-label="Done">'+(S.week.mine[i]?ic('check'):'')+'</button>':'<span class="spchk n">'+(i+1)+'</span>')+'<span class="'+(role==='student'&&S.week.mine[i]?'dn':'')+'">'+esc(o)+'</span></li>').join('')+'</ul>':'')+
  '<div class="spwk-t"><span class="spt-i">'+ic('pin')+'</span><span><b>'+esc(t.title)+'</b><small>Due '+D.fd(t.due)+(mod?' · '+done+' of '+t.of+' handed in':'')+'</small></span>'+
  (role==='student'?(myHand?'<span class="spwk-ok">'+ic('circle-check')+(myHand.waiting?'Sent':'Handed in')+'</span>':'<button class="spill" data-cwgo="'+t.id+'">Hand in</button>'):mod?'<button class="spill s" data-cwgo="'+t.id+'">Hand-ins</button>':'')+'</div></section>'}
const SPX_IC={Piano:'piano',Guitar:'guitar',Violin:'music-2',Drums:'drum',Voice:'mic-vocal',Theory:'book-open'};
function spxApp(k){const v=spxView(k,true),role=spxRole(),mod=spxMod(),S=spx(k),kind=portalOf(),online=k.mode&&k.mode!=='onsite',me=spxMe(k),nx=nextOf(k),d=SPXS.draft;
 const back=role==='admin'?['#classes/'+k.id,'Class record']:kind==='teach'?['#teach/today','Today']:kind==='kids'?['#kids/home','Home']:['#learn/today','Today'];
 const mine=role==='admin'?[k]:kind==='teach'?T_CLS:kind==='kids'?[KCLS()]:ME_S.classes.map(clsById).filter(Boolean);
 const href=c=>role==='admin'?'#classroom/'+c.id:kind==='teach'?'#teach/classroom-'+c.id:kind==='kids'?'#kids/space':'#learn/classroom-'+c.id;
 const tabs=v.tabs.filter(t=>t[0]!=='about');if(SPXS.tab==='about')SPXS.tab='feed';
 const myHand=S.posts.find(p=>p.task===S.task.id&&p.by===me&&!p.removed),ro=rosterOf(k);
 let body=v.body,comp='';
 if(SPXS.tab==='feed'){const vis=S.posts.filter(p=>!p.removed&&(mod||!p.waiting||p.by===me)),list=vis.filter(p=>S.allWeeks||p.week===S.week.n),older=vis.length-list.length;
  const ord=list.filter(p=>p.pinned).concat(list.filter(p=>!p.pinned).sort((a,b)=>b.at-a.at)),att=SPXS.att||d.files.length;
  comp='<form class="spdock'+(att?' open':'')+'" data-spcomp><div class="spdock-r"><span class="spdock-me">'+avS(me)+'</span><button type="button" class="spdock-p" data-spplus aria-label="Add audio, video or a photo" aria-expanded="'+!!att+'">'+ic(SPXS.att?'x':'plus')+'</button><textarea id="spq" rows="1" placeholder="'+(mod?'Write to the class':'Share your playing or ask a question')+'">'+esc(d.text)+'</textarea><button class="spdock-s" aria-label="Post">'+ic('arrow-up')+'</button></div>'+
   '<div class="spdock-x">'+d.files.map((f,i)=>'<span class="spfile">'+ic(f==='video'?'video':f==='audio'?'mic':'image')+(f==='audio'?'Recording':f==='video'?'Video':'Photo')+'<button type="button" data-sprm="'+i+'" aria-label="Remove">'+ic('x')+'</button></span>').join('')+
   '<button type="button" data-spatt="audio">'+ic('mic')+'Audio</button><button type="button" data-spatt="video">'+ic('video')+'Video</button><button type="button" data-spatt="photo">'+ic('image')+'Photo</button>'+
   (role==='student'&&!myHand?'<label class="sptog"><input type="checkbox" data-spfor'+(d.forTask?' checked':'')+'><span>Hand in for the task</span></label>':'')+'<span class="sp"></span><button class="spill spdock-post">Post</button></div></form>';
  body='<div class="spwk-m">'+spxWeek(k,S,role,mod)+'</div>'+comp+'<div class="spfeed">'+(ord.map(p=>spxPost(k,S,p)).join('')||'<div class="u-empty"><p>Nothing here yet this week.</p></div>')+'</div>'+
   (older?'<button class="spmore" data-spweeks>'+ic('chevron-down')+'Earlier weeks · '+older+'</button>':S.allWeeks?'<button class="spmore" data-spweeks>'+ic('chevron-up')+'Only this week</button>':'')}
 const up=[S.task].concat(S.tasks.filter(x=>x.due>NOW&&x!==S.task));
 const aside='<aside class="spa-side">'+spxWeek(k,S,role,mod)+
  '<section class="spa-card"><h3>Next class</h3>'+(nx?'<div class="spa-next"><span class="spa-date"><small>'+DAYS[nx.day]+'</small><b>'+nx.date.getDate()+'</b></span><span><b>'+hh(nx.hour)+' · '+esc(online?'Online':k.room)+'</b><small>'+esc(k.teacher)+'</small></span>'+(online?'<button class="spill" data-spmeet>'+ic('video')+'Join</button>':'')+'</div>':'<p class="spmut">Nothing booked</p>')+'</section>'+
  '<section class="spa-card"><h3>Due</h3>'+up.slice(0,3).map(x=>'<button class="spa-due" data-sptab="tasks"><span>'+esc(x.title)+'</span><small>'+D.fd(x.due)+'</small></button>').join('')+'</section>'+
  '<section class="spa-card"><h3>People</h3><button class="spa-ppl" data-sppeople><span class="spa-stack">'+[k.teacher].concat(ro.slice(0,4).map(x=>x.name)).map(avS).join('')+'</span><span>'+pl(ro.length,'student')+' and '+esc(lastName(k.teacher))+'</span>'+ic('chevron-right')+'</button></section></aside>';
 $('#app').innerHTML='<div class="cl spa">'+
  '<nav class="spa-rail" aria-label="Class spaces"><a class="spa-back" href="'+back[0]+'">'+ic('chevron-left')+'<span>'+back[1]+'</span></a><p class="spa-lbl">Class spaces</p>'+
   mine.map(c=>'<a class="spa-ri'+(c.id===k.id?' on':'')+'" href="'+href(c)+'"'+(c.id===k.id?' aria-current="page"':'')+'>'+ic(SPX_IC[courseOf(c)]||'music')+'<span>'+esc(c.name)+'</span>'+(mod&&spx(c).held.length?'<i>'+spx(c).held.length+'</i>':'')+'</a>').join('')+
   '<span class="sp"></span><div class="spa-me">'+avS(me)+'<span><b>'+esc(me)+'</b><small>'+(mod?role==='admin'?'Office':'Teacher':'Student')+'</small></span></div></nav>'+
  '<main class="spa-main"><div class="spa-col">'+
   '<div class="spa-bar"><a class="spa-back" href="'+back[0]+'">'+ic('chevron-left')+'<span>'+back[1]+'</span></a><span class="sp"></span><button class="spa-more" data-sppeople aria-label="People and rules">'+ic('ellipsis')+'</button></div>'+
   '<header class="spa-head"><div><small>'+esc(courseOf(k)+' · '+k.day+' '+hh(k.hour)+' · '+(online?'Online':k.room))+'</small><h1 class="spa-h">'+esc(k.name)+'</h1></div><button class="spa-more" data-sppeople aria-label="People and rules">'+ic('ellipsis')+'</button></header>'+
   '<div class="spa-seg" role="tablist">'+tabs.map(t=>'<button role="tab" aria-selected="'+(SPXS.tab===t[0])+'" class="'+(SPXS.tab===t[0]?'on':'')+'" data-sptab="'+t[0]+'">'+t[1]+'</button>').join('')+'</div>'+
   '<div class="pg spx">'+body+'</div></div>'+aside+'</main>'+(SPXS.people?spxPeople(k,mod):'')+
  '<div class="toast" id="toast" role="status">'+ic('circle-check')+'<span id="tmsg"></span><button id="tundo" hidden>Undo</button></div></div>';
 document.title=k.name+' · Class space';if(window.lucide)lucide.createIcons({attrs:{class:'ac-ico'}})}
function spxPeople(k,mod){const ro=rosterOf(k),rules=mod?SPX_RULES:SPX_RULES_KID;
 return '<div class="spsheet-bg" data-sppeople-x><div class="spsheet" role="dialog" aria-modal="true" aria-label="'+esc(k.name)+'"><header><b>'+esc(k.name)+'</b><button class="spsheet-d" data-sppeople-x>Done</button></header>'+
  '<section class="sprules">'+rules.map(r=>'<p>'+ic(r[0])+'<span>'+esc(r[1])+'</span></p>').join('')+'</section>'+
  '<p class="spsheet-n">'+pl(ro.length,'student')+' · 1 teacher</p><div class="spgl">'+[[k.teacher,'Teacher']].concat(ro.map(x=>[x.name,'Student'])).map(x=>'<div>'+avS(x[0])+'<span><b>'+esc(x[0])+'</b><small>'+x[1]+'</small></span></div>').join('')+'</div></div></div>'}
document.addEventListener('click',e=>{const t=e.target.closest('[data-spwk],[data-spplus],[data-sppeople],[data-sppeople-x]');if(!t)return;
 if(t.hasAttribute('data-sppeople-x')&&e.target.closest('.spsheet')&&!e.target.closest('.spsheet-d'))return;
 e.preventDefault();e.stopPropagation();
 if(t.hasAttribute('data-spwk'))SPXS.wk=SPXS.wk===false;
 if(t.hasAttribute('data-spplus'))SPXS.att=!SPXS.att;
 if(t.hasAttribute('data-sppeople'))SPXS.people=true;
 if(t.hasAttribute('data-sppeople-x'))SPXS.people=false;
 keepScroll(render);if(t.hasAttribute('data-spplus'))setTimeout(()=>{const q=document.getElementById('spq');if(q)q.focus()},30)},true);
document.addEventListener('keydown',e=>{if(e.key==='Escape'&&SPXS.people){SPXS.people=false;keepScroll(render)}});
