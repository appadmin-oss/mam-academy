/* ── Children's class, rebuilt (7 Dec). One page a 7-year-old can read top to bottom:
   when class is → what we're learning this week (tick the steps) → my job for Mr Ade → messages from
   Mr Ade (read aloud, clap) → my class (first names only) → the stickers for weeks already done.
   No marks, no grades, no other children's recordings: those stay between the teacher and the family. ── */
KS.steps=KS.steps||{};KS.clap=KS.clap||{};
kClass=function(){const n=kSleeps(),k=KCLS(),S=spx(k),T=k.teacher,tl=KTL(),wk=S.week,plan=planOf(k),
  mine=S.posts.find(p=>p.task===S.task.id&&p.by===KID.name&&!p.removed),sent=mine||KS.show.st==='sent',
  dueIn=Math.max(0,Math.round((new Date(S.task.due.toDateString())-new Date(NOW.toDateString()))/864e5)),
  ticks=wk.objectives.filter((_,i)=>KS.steps[i]).length,
  notes=S.posts.filter(p=>!p.removed&&(p.by===T||p.role==='office')).sort((a,b)=>(b.pinned?1:0)-(a.pinned?1:0)||b.at-a.at).slice(0,2),
  friends=rosterOf(k).map(r=>r.name).filter(x=>x!==KID.name);
 const head='<div class="k3-top"><section class="k3-when"><small>My class · '+esc(k.name)+'</small><h1>'+(n&&n.d===0?'Class is today!':n?pl(n.d,'sleep')+' to go':'No class booked')+'</h1>'+
   (n?'<p>'+kDay(n.s)+' '+n.s.date.getDate()+' '+n.s.date.toLocaleDateString('en-GB',{month:'long'})+' at '+hh(n.s.hour)+' · '+esc(k.room)+'</p>'+kSleepRow(n):'')+
   kRead('Class is in '+(n?n.d:'a few')+' sleeps, in '+k.room+'. Bring your card, your sticks and some water.')+'</section>'+
  '<section class="k3-who"><div class="k3-t"><span class="k3-tav">'+esc(T.replace(/^(Mrs|Mr|Ms) /,'').split(' ').map(x=>x[0]).join(''))+'</span><span><b>'+esc(T)+'</b><small>your teacher</small></span></div>'+
   '<div class="k3-bring"><small>Bring</small><div class="kd-bring"><span>'+ic('id-card')+'My card</span><span>'+ic('drum')+'My sticks</span><span>'+ic('cup-soda')+'Water</span></div></div></section></div>';
 const learn='<div class="k3-row"><section class="k3-learn"><div class="k3-h"><small>This week we are learning</small>'+kRead('This week we are learning '+wk.title+'. '+wk.objectives.join('. ')+'.')+'</div><h2>'+esc(wk.title)+'</h2>'+
   '<div class="k3-steps">'+wk.objectives.map((o,i)=>'<button class="k3-step'+(KS.steps[i]?' on':'')+'" data-kstep="'+i+'" aria-pressed="'+!!KS.steps[i]+'"><span class="k3-n">'+(KS.steps[i]?ic('check'):i+1)+'</span><b>'+esc(o)+'</b></button>').join('')+'</div>'+
   '<p class="k3-prog">'+(ticks===wk.objectives.length?ic('party-popper')+'All three! Brilliant.':ic('hand')+'Tap a step when you can do it. '+ticks+' of '+wk.objectives.length)+'</p></section>'+
  '<section class="k3-job'+(sent?' done':'')+'"><small>My job for '+esc(tl)+'</small><h2>'+esc(S.task.title)+'</h2>'+
   (sent?'<p class="k3-ok">'+ic('circle-check')+'Sent! '+esc(tl)+' will listen.</p><a class="kd-small" href="#kids/show">'+ic('mic')+'Record another</a>':
    '<p>'+(dueIn===0?'Today is the day!':'Do it in the next '+pl(dueIn,'sleep')+'.')+'</p><a class="kd-big" href="#kids/show">'+ic('mic')+'Show '+esc(tl)+'</a>')+
   '<p class="k2-lock">'+ic('lock')+'Only '+esc(tl)+' and your grown-up hear it.</p></section></div>';
 const msgs='<section class="k3-sec"><div class="k3-h"><h3>From '+esc(tl)+'</h3></div><div class="k3-notes">'+notes.map(p=>{const who=p.role==='office'?'MAM Academy':tl,txt=p.text||'';
   return '<article class="k3-note"><header><span class="k3-tav sm">'+(p.role==='office'?'M':esc(T.replace(/^(Mrs|Mr|Ms) /,'').split(' ').map(x=>x[0]).join('')))+'</span><b>'+esc(who)+'</b><small>'+D.fd(p.at)+'</small></header><p>'+esc(txt)+'</p>'+
    '<footer>'+(p.media?'<button class="kd-pbtn sm" data-kmsg aria-label="Play the music">'+ic(KS.msg?'pause':'play')+'</button><span class="k3-lbl">Play the music</span>':'')+'<span class="sp"></span>'+kRead(who+' says: '+txt)+'<button class="k3-clap'+(KS.clap[p.id]?' on':'')+'" data-kclap="'+p.id+'" aria-pressed="'+!!KS.clap[p.id]+'">👏<span>'+(KS.clap[p.id]?'Clapped!':'Clap')+'</span></button></footer></article>'}).join('')+'</div></section>';
 const ppl='<div class="k3-row b"><section class="k3-sec k3-card"><div class="k3-h"><h3>My class</h3><small>'+pl(friends.length+1,'child','children')+'</small></div><div class="k3-kids"><span class="me">'+avS(KID.name)+'<b>Me</b></span>'+friends.map(f=>'<span>'+avS(f)+'<b>'+esc(f.split(' ')[0])+'</b></span>').join('')+'</div>'+
   '<a class="k3-wall" href="#kids/space">'+ic('sparkles')+'<span><b>See what everyone is playing</b><small>In Space. You can send a cheer.</small></span>'+ic('arrow-right')+'</a></section>'+
  '<section class="k3-sec k3-card"><div class="k3-h"><h3>My stickers</h3><small>'+(CL_WEEK-1)+' weeks done</small></div><div class="k3-stk">'+plan.slice(0,12).map((t,i)=>{const w=i+1,done=w<CL_WEEK,now=w===CL_WEEK;
   return '<span class="k3-sk'+(done?' done':now?' now':'')+'" title="Week '+w+': '+esc(t)+'"><i>'+(done?ic(['star','music','heart','sparkles'][i%4]):now?ic('pencil'):w)+'</i><em>'+(now?'Now':'Wk '+w)+'</em></span>'}).join('')+'</div></section></div>';
 kShell('class','My class','<div class="k3">'+head+learn+msgs+ppl+'</div>')};
/* Classwork for children is this page */
const renderK3=_render;_render=function(){const [a,b]=location.hash.slice(1).split('/');if(a==='kids'&&b&&b.startsWith('classroom'))return kClass();return renderK3()};
window.addEventListener('click',e=>{const t=e.target.closest('[data-kstep],[data-kclap]');if(!t||portalOf()!=='kids')return;e.preventDefault();e.stopImmediatePropagation();
 if(t.dataset.kstep!=null){const i=+t.dataset.kstep,was=KS.steps[i];KS.steps[i]=!was;if(!was)KS.stars+=1;return keepScroll(render)}
 if(t.dataset.kclap){KS.clap[t.dataset.kclap]=!KS.clap[t.dataset.kclap];return keepScroll(render)}},true);
