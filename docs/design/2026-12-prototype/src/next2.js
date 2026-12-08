/* ── The last three items from the research (8 Dec):
   1. Children: tap any words to hear them (Khan Academy Kids: every text element reads itself aloud).
   2. Families: comment on their own child's hand-ins, never anyone else's; checked, and held for the teacher (Seesaw families).
   3. Instructors: the lesson log keeps a note for families apart from a private staff note (My Music Staff). ── */

/* 1 ─ tap to hear */
function kSay(t){t=(t||'').replace(/\s+/g,' ').trim();if(!t)return;try{if(window.speechSynthesis){speechSynthesis.cancel();const u=new SpeechSynthesisUtterance(t);u.rate=.92;u.lang='en-GB';speechSynthesis.speak(u)}}catch(e){}}
const K_SAY_SEL='.k5-main h1,.k5-main h2,.k5-main h3,.k5-main p,.k5-main b,.k5-main small,.k5-main li>span,.k5-main .k3-step b,.k5-lm h1,.k5-lm h2,.k5-lm b,.k5-lm small';
document.addEventListener('click',e=>{if(portalOf()!=='kids'||KS.voice===false)return;const el=e.target.closest(K_SAY_SEL);if(!el||e.target.closest('button,a,input,textarea,select'))return;
 kSay(el.innerText);el.classList.add('k5-said');setTimeout(()=>el.classList.remove('k5-said'),1400)});
/* buttons and links say their name when pressed and held, so they still work with one tap */
let kHold=null;document.addEventListener('pointerdown',e=>{if(portalOf()!=='kids'||KS.voice===false)return;const b=e.target.closest('.k5 a,.k5 button');if(!b)return;clearTimeout(kHold);kHold=setTimeout(()=>{kSay(b.getAttribute('aria-label')||b.innerText);b.classList.add('k5-said');setTimeout(()=>b.classList.remove('k5-said'),1400)},550)});
['pointerup','pointerleave','pointercancel'].forEach(n=>document.addEventListener(n,()=>clearTimeout(kHold)));
/* say what the speaker buttons already promise: read the page's words, not a toast */
document.addEventListener('click',e=>{const r=e.target.closest('.k5 .kd-read');if(!r||KS.voice===false)return;const sec=r.closest('section,header,.k5-h,.k5-hi')||document.querySelector('.k5-main');const said=r.dataset.ksay||[...sec.querySelectorAll('h1,h2,p')].map(x=>x.innerText).join('. ');kSay(said)},true);
const kHomeN2=kHome;kHome=function(){kHomeN2();const m=document.querySelector('.k5-home');if(m&&KS.voice!==false&&!KS.tapHint)m.insertAdjacentHTML('afterbegin','<p class="k5-tip">'+ic('hand')+'Tap any words to hear them. Press and hold a button to hear what it does.<button class="lk sm" data-ktipok>Got it</button></p>')};

/* 2 ─ family comments on their own child's hand-ins */
const FHAND={k4:[{id:'fh1',t:'Romanza, bars 1–8, slowly',at:dayDate(-1,3),mark:'Steady pulse: Secure · Hands together: Working',voice:true},{id:'fh2',t:'C major scale, two octaves',at:dayDate(-2,3),mark:'Secure · Secure',voice:false}],k6:[{id:'fh3',t:'O Holy Night, alto line',at:dayDate(-1,4),mark:null,voice:false}]};
const FCOM={fh1:[{by:'Mr Femi Ojo',t:'Lovely tone. Keep the thumb relaxed in bar 12.',st:'ok'}]};
function famHandCard(k){const L=FHAND[k.id]||FHAND[k.classes[0]]||[],c=clsById(k.classes[0]);if(!L.length)return '';
 return '<section class="fh"><header><h3>'+esc(k.first)+'’s hand-ins</h3><small>'+ic('lock')+'Only you, '+esc(k.first)+' and '+esc(c.teacher)+' see these.</small></header>'+L.map(h=>{const cs=FCOM[h.id]||[];
  return '<article class="fh-i"><div class="fh-top"><button class="k5-pb" data-ptoast="Plays '+esc(k.first)+'’s recording" aria-label="Play">'+ic('play')+'</button><span><b>'+esc(h.t)+'</b><small>Handed in '+D.fd(h.at)+(h.mark?' · '+esc(h.mark):' · '+esc(c.teacher.split(' ').slice(0,2).join(' '))+' will listen')+'</small></span></div>'+
   (h.voice?'<div class="fh-voice">'+ic('audio-lines')+esc(c.teacher)+' replied with a voice note</div>':'')+
   (cs.length?'<ul class="fh-cs">'+cs.map(x=>'<li class="'+x.st+'"><b>'+esc(x.by)+'</b>'+esc(x.t)+(x.st==='held'?'<em>'+ic('clock')+'Waiting for '+esc(c.teacher)+' to see it first</em>':x.st==='blocked'?'<em>'+ic('shield-alert')+'Not sent: '+esc(x.why)+'</em>':'')+'</li>').join('')+'</ul>':'')+
   '<form class="fh-add" data-fhform="'+h.id+'|'+k.id+'"><input name="t" placeholder="Say something to '+esc(k.first)+'…" aria-label="Comment on '+esc(h.t)+'" maxlength="280"><button class="spill s" type="submit">Send</button></form></article>'}).join('')+'</section>'}
document.addEventListener('submit',e=>{const f=e.target.closest('[data-fhform]');if(!f)return;e.preventDefault();const [hid,kid]=f.dataset.fhform.split('|'),t=f.t.value.trim();if(!t)return;
 const chk=typeof msCheck==='function'?msCheck(t,PFAM.guardian,{}):null;(FCOM[hid]=FCOM[hid]||[]).push({by:PFAM.guardian.split(' ')[0]+' (you)',t,st:chk?'blocked':'held',why:chk?chk.why.toLowerCase():''});
 keepScroll(render);toast(chk?'Not sent: '+chk.why.toLowerCase():'Sent. '+clsById(STU.find(s=>s.id===kid).classes[0]).teacher+' sees it first, then '+STU.find(s=>s.id===kid).first+'.')});

/* 3 ─ family note and private note in the lesson log */
const LPFAM={};
const renderN2=_render;_render=function(){renderN2();const h=location.hash.slice(1),[a,b,c]=h.split('/');
 if(a==='parent'&&b&&b.startsWith('child-')){const k=PKIDS.find(x=>'child-'+x.id===b||'child-'+x.classes[0]===b);const g=document.querySelector('.scroll .pg');if(k&&g&&!g.querySelector('.fh')&&!c){const cards=g.querySelectorAll('section, .card, [class*="-card"]');const tgt=[...g.children].pop();tgt.insertAdjacentHTML('afterend',famHandCard(k))}}
 if(a==='teach'&&b==='plan'&&c){const ta=document.querySelector('textarea[data-lpf="notes"]');if(ta&&!document.querySelector('[data-lpfam]')){const ro=ta.hasAttribute('readonly');
  ta.insertAdjacentHTML('beforebegin','<label class="lp-nl" for="lpfam">'+ic('users')+'For families <small>They see this on their Home after you log the lesson. Checked before it sends.</small></label><textarea id="lpfam" class="lp-in" data-lpfam="'+c+'" rows="2" placeholder="What we did and what to practise this week"'+(ro?' readonly':'')+'>'+esc(LPFAM[c]||'')+'</textarea><label class="lp-nl">'+ic('lock')+'Private <small>Staff only. Never shown to families or students.</small></label>');
  ta.placeholder='Who needs a follow-up, anything the office should know'}}};
document.addEventListener('input',e=>{const t=e.target.closest('[data-lpfam]');if(!t)return;LPFAM[t.dataset.lpfam]=t.value;
 const chk=typeof msCheck==='function'&&t.value.trim()?msCheck(t.value,ME_T.name,{}):null;let w=t.nextElementSibling&&t.nextElementSibling.classList.contains('lp-warn')?t.nextElementSibling:null;
 if(chk){if(!w){t.insertAdjacentHTML('afterend','<p class="lp-warn"></p>');w=t.nextElementSibling}w.innerHTML=ic('shield-alert')+'Families won’t see this until the office checks it: '+esc(chk.why.toLowerCase())+'.'}else if(w)w.remove()});
document.addEventListener('click',e=>{const t=e.target.closest('[data-ktipok]');if(!t)return;KS.tapHint=1;t.closest('.k5-tip').remove()});
/* the family note reaches the families of that class once the lesson is logged (and only if the check let it through) */
const FN_SENT={};
function famNotesSync(){Object.keys(LPFAM).forEach(id=>{const txt=(LPFAM[id]||'').trim();if(!txt||FN_SENT[id]===txt)return;
 const s=[-12,-11,-10,-9,-8,-7,-6,-5,-4,-3,-2,-1,0,1].flatMap(w=>sessionsOf(w)).find(x=>sid(x)===id);if(!s)return;const L=lpGet(s);if(!['taught','signed'].includes(L.st))return;
 if(typeof msCheck==='function'&&msCheck(txt,ME_T.name,{})){FN_SENT[id]=txt;return}
 (FNOTES[s.cls.id]=FNOTES[s.cls.id]||[]).unshift([new Date(NOW),s.cls.teacher||ME_T.name,txt]);FN_SENT[id]=txt})}
const renderN3=_render;_render=function(){if(location.hash.startsWith('#parent'))famNotesSync();return renderN3()};
