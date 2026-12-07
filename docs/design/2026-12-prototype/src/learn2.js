/* ── Student portal, rebuilt around one question: "what should I do now?" ──
   Today gives one next step, today's routine and the class ahead (with what it will cover).
   Practice is a guided session: steps from the teacher's last note, a timer per step, a metronome,
   and a private log. The sidebar is shorter: four daily things, then "Together" and "Me". */
PNAV.learn.length=0;
PNAV.learn.push([null,[['today','Today','sun'],['practice','Practice','timer'],['handins','Hand-ins','upload',{n:SUBS_S.filter(s=>s.st==='todo').length||undefined}],['progress','Progress','trending-up']]],
 ['Together',[['spaces','Community','messages-square'],['challenges','Challenges','trophy'],['recitals','Recitals','ticket']]],
 ['Me',[['repertoire','My pieces','library'],['card','My card','id-card'],['store','Store','shopping-bag'],['help','Help and safety','life-buoy']]]);

const myCls=()=>clsById(ME_S.classes[0]);
const myPiece=()=>{const o=RECITALS[0].order.find(o=>o[0]===ME_S.name);return o?o[2]:'Your piece'};
const lastNote=()=>SUBS_S.filter(x=>x.fb).slice(-1)[0];
const todayIdx=()=>NOW.getDay(); /* PRACT arrays run Sun..Sat */
const practisedToday=()=>((PRACT[ME_S.id]||[])[todayIdx()]||0);
/* the routine for a session, built from what the teacher said last */
function routine(){const fb=lastNote(),piece=myPiece();return [
 {t:'Warm up',s:'C major scale, slowly, then G major',m:5,i:'flame'},
 {t:piece+': the tricky bit',s:fb?'Your teacher said: “'+fb.fb.split('. ').slice(-1)[0].replace(/\.$/,'')+'.” Bars 9–16, half speed.':'Bars 9–16, half speed.',m:10,i:'target'},
 {t:piece+', all the way through',s:'Don’t stop for mistakes. Just keep going.',m:5,i:'play'},
 {t:'Record a take (optional)',s:'Thirty seconds is plenty. It goes to your teacher only if you hand it in.',m:0,i:'mic'}]}
const RT_DONE={};

/* what to do now, in one line */
function doNow(){const due=SUBS_S.filter(s=>s.st==='todo').sort((a,b)=>a.due-b.due)[0],dd=due?Math.ceil((due.due-NOW)/864e5):99,mins=practisedToday(),left=routine().filter((r,i)=>r.m&&!RT_DONE[i]);
 if(due&&dd<=2)return {i:'upload',t:'Hand in “'+due.t+'”',s:dd<=0?'Due today':'Due in '+pl(dd,'day'),cta:'Record and hand in',go:'learn/handins'};
 if(mins<20&&left.length)return {i:'timer',t:'Practise for 20 minutes',s:left.length+' steps: '+left.map(r=>r.t).join(' · '),cta:'Start practising',go:'learn/practice'};
 if(due)return {i:'upload',t:'Next: “'+due.t+'”',s:'Due '+D.fd(due.due)+'. You’ve practised today, so this can wait.',cta:'Open hand-ins',go:'learn/handins'};
 return {i:'circle-check',t:'You’re done for today',s:'Nice work. Rest your hands.',done:1}}

function nextBox(){const s=kidNext(ME_S);if(!s)return '';const k=s.cls,st=startOf(s),mins=Math.round((st-NOW)/6e4),online=isOnline(s),today=s.date.toDateString()===NOW.toDateString();
 const wk=typeof termWeek==='function'?termWeek(s.date):0,topic=wk&&typeof planOf==='function'?planOf(k)[wk-1]:'';
 const when=today?(mins>0?'Today · in '+(mins>=60?Math.floor(mins/60)+' h '+(mins%60)+' min':mins+' min'):'Today · now'):mins<48*60?'Tomorrow':'In '+Math.ceil(mins/1440)+' days';
 let cta;if(online)cta=mins<=10?'<button class="pk-cta" data-ltoast="Opening Google Meet…">'+ic('video')+'Join Google Meet</button>':'<button class="pk-cta" disabled>'+ic('video')+'Join opens '+String(s.hour-1).padStart(2,'0')+':50</button>';
 else cta=today?'<a class="pk-cta" href="#learn/card">'+ic('qr-code')+'Show my card at the door</a>':'<button class="pk-cta ghost" data-lics>'+ic('calendar-plus')+'Add to my calendar</button>';
 return '<section class="pk-hero ln-hero"><span class="pk-tag"><i></i>Next class</span><h2>'+esc(k.name)+' · '+DAYS[s.day]+' '+s.date.getDate()+' · '+hh(s.hour)+'</h2><p>'+when+' · '+(online?'Online':esc(s.room))+' · '+esc(s.teacher)+(s.cover?' (cover)':'')+'</p>'+
  (s.away?'<p class="ln-away">'+ic('info')+esc(k.teacher)+' is away that day. The office is arranging cover and will tell you who by Thursday.</p>':'')+
  (topic?'<dl class="ln-dl"><div><dt>In class</dt><dd>Week '+wk+' · '+esc(topic)+'</dd></div><div><dt>Bring</dt><dd>'+esc((ME_S.inst||['Instrument'])[0])+', your notebook'+(online?'':' and your card')+'</dd></div></dl>':'')+
  '<div class="pk-hero-a">'+cta+'</div></section>'}

sToday=function(){const n=doNow(),R=routine(),fb=lastNote(),w=PRACT[ME_S.id]||[0,0,0,0,0,0,0],days=['Sun','Mon','Tue','Wed','Thu','Fri','Sat'],order=[0,1,2,3,4,5,6],ti=todayIdx(),pdays=w.filter(x=>x>0).length;
 const nextItem=STORE.filter(i=>i.pts&&i.stock).sort((a,b)=>a.pts-b.pts).find(i=>i.pts>SPTS.pts);
 shell('today',['Today'],'<div class="pg ph2"><p class="tt-date">'+D.fd(NOW)+' · Lagos</p><h1 class="pk-h">Hi, '+esc(ME_S.first)+'</h1><div class="pk-grid"><div>'+
  '<section class="ln-now'+(n.done?' done':'')+'"><span class="ln-ni">'+ic(n.i)+'</span><span class="ln-nt"><small>Do this now</small><b>'+esc(n.t)+'</b><em>'+esc(n.s)+'</em></span>'+(n.cta?'<a class="u-btn" href="#'+n.go+'">'+esc(n.cta)+'</a>':'')+'</section>'+
  '<h3 class="pk-sh2">Today’s practice <span class="ln-mins">'+practisedToday()+' of 20 min</span></h3><div class="pk-list ln-rt">'+R.map((r,i)=>'<button class="pk-row'+(RT_DONE[i]?' done':'')+'" data-lrt="'+i+'" aria-pressed="'+!!RT_DONE[i]+'"><span class="pk-ico lt">'+ic(RT_DONE[i]?'circle-check':r.i)+'</span><span class="pk-rt"><b>'+esc(r.t)+'</b><small>'+esc(r.s)+'</small></span><span class="ln-m">'+(r.m?r.m+' min':'')+'</span></button>').join('')+'</div>'+
  nextBox()+
  '</div><div>'+
  (fb?'<h3 class="pk-sh2">Latest from your teacher</h3><div class="pk-list"><div class="pk-row"><span class="pk-ico">'+ic('award')+'</span><span class="pk-rt"><b>'+esc(fb.fb)+'</b><small>'+esc(fb.t)+' · '+BANDS[fb.band]+'</small></span></div></div>':'')+
  '<h3 class="pk-sh2">This week</h3><div class="ln-wk">'+order.map(i=>'<span class="'+(i===ti?'today ':'')+(w[i]?'on':'')+'"><small>'+days[i].slice(0,1)+'</small><i>'+(w[i]?ic('check'):'')+'</i><em>'+(w[i]?w[i]+'′':'')+'</em></span>').join('')+'</div>'+
  '<p class="ln-wkp">'+(pdays>=5?'Goal reached: '+pdays+' days this week.':pl(5-pdays,'more day')+' for this week’s goal of 5.')+'</p>'+
  '<h3 class="pk-sh2">Points</h3><div class="pk-list"><div class="pk-row"><span class="pk-ico">'+ic('star')+'</span><span class="pk-rt"><b>'+SPTS.pts+' points</b><small>'+(nextItem?(nextItem.pts-SPTS.pts)+' more for '+esc(nextItem.name):'Spend them in the store')+'</small></span><a class="g2-go" href="#learn/store">Store</a></div>'+
  '<a class="pk-row" href="#learn/challenges"><span class="pk-ico lt">'+ic('trophy')+'</span><span class="pk-rt"><b>This week’s challenge</b><small>'+esc((CHAL[0]||{t:'Practise five days'}).t)+'</small></span>'+ic('chevron-right')+'</a></div>'+
  '</div></div></div>')};

/* ── practice: a guided session ── */
const PS={step:0,on:false,left:null,iv:null,bpm:72,met:false,mi:null,feel:'',note:'',beat:0};
const stepSecs=i=>(routine()[i].m||0)*60;
function psTick(){if(!PS.on)return;PS.left--;const el=document.getElementById('psT');if(el)el.textContent=mmss(PS.left);
 const add=document.getElementById('psM');if(PS.left%60===0){const w=PRACT[ME_S.id];if(w)w[todayIdx()]+=1;if(add)add.textContent=practisedToday()+' min today'}
 if(PS.left<=0){RT_DONE[PS.step]=1;SPTS.pts+=5;const R=routine();let n=PS.step+1;while(n<R.length&&!R[n].m)n++;if(n>=R.length){psStop();PS.step=R.length-1;keepScroll(render);return toast('Session done · +15 points. Record a take if you like.')}PS.step=n;PS.left=stepSecs(n);keepScroll(render);toast('Next: '+R[n].t)}}
const mmss=s=>String(Math.floor(Math.max(0,s)/60)).padStart(2,'0')+':'+String(Math.max(0,s)%60).padStart(2,'0');
function psStop(){PS.on=false;clearInterval(PS.iv);PS.iv=null}
let actx=null;function click(acc){try{actx=actx||new (window.AudioContext||window.webkitAudioContext)();const o=actx.createOscillator(),g=actx.createGain();o.frequency.value=acc?1400:950;g.gain.value=.12;o.connect(g);g.connect(actx.destination);o.start();g.gain.exponentialRampToValueAtTime(.0001,actx.currentTime+.05);o.stop(actx.currentTime+.06)}catch(e){}}
function metStart(){clearInterval(PS.mi);PS.beat=0;PS.mi=setInterval(()=>{const d=document.getElementById('psDot');PS.beat=(PS.beat+1)%4;click(PS.beat===0);if(d){d.classList.remove('on');void d.offsetWidth;d.classList.add('on');d.dataset.b=PS.beat+1}},60000/PS.bpm)}
sPractice=function(){const R=routine(),w=PRACT[ME_S.id]||[0,0,0,0,0,0,0],days=['Sun','Mon','Tue','Wed','Thu','Fri','Sat'],order=[0,1,2,3,4,5,6];if(PS.left==null)PS.left=stepSecs(PS.step);
 const cur=R[PS.step];
 shell('practice',['Practice'],'<div class="pg">'+head('Practice','<span class="u-tag" id="psM">'+practisedToday()+' min today</span>')+'<div class="ps">'+
  '<section class="ps-main"><p class="ps-step">Step '+(PS.step+1)+' of '+R.length+'</p><h2>'+esc(cur.t)+'</h2><p class="ps-s">'+esc(cur.s)+'</p>'+
  (cur.m?'<b class="ps-t" id="psT">'+mmss(PS.left)+'</b><div class="ps-a"><button class="u-btn" data-ps="go">'+ic(PS.on?'pause':'play')+(PS.on?'Pause':PS.left<stepSecs(PS.step)?'Carry on':'Start')+'</button><button class="u-btn s" data-ps="skip">'+ic('skip-forward')+'Next step</button></div>':
   '<div class="ps-a"><a class="u-btn" href="#learn/handins">'+ic('mic')+'Record a take</a><button class="u-btn s" data-ps="restart">'+ic('rotate-ccw')+'Start again</button></div>')+
  '<ol class="ps-steps">'+R.map((r,i)=>'<li class="'+(i===PS.step?'on ':'')+(RT_DONE[i]?'done':'')+'"><button data-ps="to" data-i="'+i+'">'+ic(RT_DONE[i]?'circle-check':i===PS.step?'circle-dot':'circle')+'<span>'+esc(r.t)+'</span><small>'+(r.m?r.m+' min':'')+'</small></button></li>').join('')+'</ol></section>'+
  '<aside class="ps-side">'+
   '<section class="ps-card"><h3>Metronome</h3><div class="ps-met"><button class="ap-btn" data-ps="slower" aria-label="Slower">'+ic('minus')+'</button><span><b>'+PS.bpm+'</b><small>beats a minute</small></span><button class="ap-btn" data-ps="faster" aria-label="Faster">'+ic('plus')+'</button><i id="psDot" class="ps-dot"></i></div><button class="u-btn '+(PS.met?'':'s ')+'sm ps-mb" data-ps="met">'+ic(PS.met?'square':'play')+(PS.met?'Stop':'Start')+' the metronome</button><p class="ps-tip">Half speed first. Go up by 4 when it feels easy three times in a row.</p></section>'+
   '<section class="ps-card"><h3>This week</h3><div class="ln-wk sm">'+order.map(i=>'<span class="'+(i===todayIdx()?'today ':'')+(w[i]?'on':'')+'"><small>'+days[i].slice(0,1)+'</small><i>'+(w[i]?ic('check'):'')+'</i><em>'+(w[i]?w[i]+'′':'')+'</em></span>').join('')+'</div></section>'+
   '<section class="ps-card"><h3>How did it go?</h3><div class="ps-feel">'+['Easy','OK','Hard'].map(f=>'<button data-ps="feel" data-f="'+f+'" aria-pressed="'+(PS.feel===f)+'">'+f+'</button>').join('')+'</div><textarea id="psNote" rows="3" placeholder="A note for yourself: what was tricky, what clicked">'+esc(PS.note)+'</textarea><button class="u-btn s sm" data-ps="log">'+ic('notebook-pen')+'Save to my log</button><p class="ps-tip">Your notes stay yours. Your family sees days and minutes, not what you wrote.</p></section>'+
  '</aside></div></div>')};
window.addEventListener('click',e=>{const t=e.target.closest('[data-ps],[data-lrt],[data-lics],[data-ltoast]');if(!t)return;e.preventDefault();e.stopImmediatePropagation();
 if(t.dataset.ltoast)return toast(t.dataset.ltoast);
 if(t.hasAttribute('data-lics'))return (saveFile('mam-next-class.ics','BEGIN:VCALENDAR\nVERSION:2.0\nBEGIN:VEVENT\nSUMMARY:'+myCls().name+'\nLOCATION:MAM Academy · '+myCls().room+'\nEND:VEVENT\nEND:VCALENDAR'),toast('Added. Your calendar will remind you the night before.'));
 if(t.dataset.lrt!=null){const i=+t.dataset.lrt;RT_DONE[i]=!RT_DONE[i];if(RT_DONE[i]){SPTS.pts+=5;const m=routine()[i].m;const w=PRACT[ME_S.id];if(w&&m)w[todayIdx()]+=m}keepScroll(render);if(RT_DONE[i])toast('+5 points');return}
 const a=t.dataset.ps;
 if(a==='go'){if(PS.on){psStop();return keepScroll(render)}PS.on=true;PS.iv=setInterval(psTick,1000);return keepScroll(render)}
 if(a==='skip'){psStop();const R=routine();PS.step=Math.min(R.length-1,PS.step+1);PS.left=stepSecs(PS.step);return keepScroll(render)}
 if(a==='to'){psStop();PS.step=+t.dataset.i;PS.left=stepSecs(PS.step);return keepScroll(render)}
 if(a==='restart'){psStop();PS.step=0;PS.left=stepSecs(0);Object.keys(RT_DONE).forEach(k=>delete RT_DONE[k]);return keepScroll(render)}
 if(a==='slower'||a==='faster'){PS.bpm=Math.max(40,Math.min(200,PS.bpm+(a==='faster'?4:-4)));if(PS.met)metStart();return keepScroll(render)}
 if(a==='met'){PS.met=!PS.met;if(PS.met)metStart();else clearInterval(PS.mi);return keepScroll(render)}
 if(a==='feel'){PS.feel=t.dataset.f;return keepScroll(render)}
 if(a==='log'){const el=document.getElementById('psNote');PS.note='';if(el)el.value='';toast('Saved to your log'+(PS.feel?' · felt '+PS.feel.toLowerCase():''));PS.feel='';return keepScroll(render)}
},true);
document.addEventListener('input',e=>{if(e.target.id==='psNote')PS.note=e.target.value});
/* leaving Practice stops the clock and the metronome */
const renderLN=_render;_render=function(){const [a,b]=location.hash.slice(1).split('/');if(!(a==='learn'&&b==='practice')){if(PS.on){psStop()}if(PS.met){PS.met=false;clearInterval(PS.mi)}}return renderLN()};
